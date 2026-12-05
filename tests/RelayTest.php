<?php

namespace Werneck\LlmRelay\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Werneck\LlmRelay\Attempt;
use Werneck\LlmRelay\Events\AttemptFinished;
use Werneck\LlmRelay\Exceptions\AllTargetsFailed;
use Werneck\LlmRelay\Exceptions\BudgetExceeded;
use Werneck\LlmRelay\Facades\LlmRelay;

class RelayTest extends TestCase
{
    public function test_it_returns_the_answer_of_the_first_model(): void
    {
        Http::fake(['primary.test/*' => Http::response($this->openAiAnswer('Olá!'))]);

        $response = LlmRelay::chat('Diga olá');

        $this->assertSame('Olá!', $response->content);
        $this->assertSame('primary', $response->provider);
        $this->assertSame('model-one', $response->model);
        $this->assertSame(10, $response->promptTokens);
        $this->assertFalse($response->cached);

        Http::assertSent(fn (Request $r) => $r['model'] === 'model-one'
            && $r['messages'] === [['role' => 'user', 'content' => 'Diga olá']]);
    }

    public function test_it_falls_back_to_the_next_model_when_the_first_one_fails(): void
    {
        Http::fake([
            'primary.test/*' => Http::response('down', 503),
            'backup.test/*' => Http::response($this->openAiAnswer('from backup')),
        ]);

        $response = LlmRelay::chat('ping');

        $this->assertSame('from backup', $response->content);
        $this->assertSame('model-two', $response->model);
        // Both keys of the primary provider were tried before falling back.
        $this->assertCount(3, $response->attempts);
        $this->assertSame([Attempt::ERROR, Attempt::ERROR, Attempt::SUCCESS], array_map(fn ($a) => $a->status, $response->attempts));
    }

    public function test_a_rate_limited_key_is_rotated_out_and_cooled_down(): void
    {
        Http::fake(function (Request $request) {
            if ($request->hasHeader('Authorization', 'Bearer key-a')) {
                return Http::response('slow down', 429);
            }

            return Http::response($this->openAiAnswer('answered by key-b'));
        });

        $first = LlmRelay::chat('first', options: ['cache' => false]);
        $this->assertSame('answered by key-b', $first->content);
        $this->assertSame(Attempt::RATE_LIMITED, $first->attempts[0]->status);

        $second = LlmRelay::chat('second', options: ['cache' => false]);
        // key-a is cooling down, so it is not tried again.
        $this->assertCount(1, $second->attempts);

        Http::assertSentCount(3);
    }

    public function test_identical_requests_are_served_from_the_cache(): void
    {
        Http::fake(['primary.test/*' => Http::response($this->openAiAnswer('cached answer'))]);

        LlmRelay::chat('same question');
        $again = LlmRelay::chat('same question');

        $this->assertTrue($again->cached);
        $this->assertSame('cached answer', $again->content);
        $this->assertSame(0.0, $again->costUsd);
        Http::assertSentCount(1);
    }

    public function test_cost_comes_from_the_provider_or_from_the_price_table(): void
    {
        config()->set('llm-relay.prices', ['model-two' => ['input' => 1.0, 'output' => 2.0]]);
        $this->app->forgetInstance(\Werneck\LlmRelay\Relay::class);
        LlmRelay::clearResolvedInstances();

        Http::fake([
            'primary.test/*' => Http::sequence()
                ->push($this->openAiAnswer('reported', ['cost' => 0.0123]))
                ->push('down', 500)
                ->push('down', 500),
            'backup.test/*' => Http::response($this->openAiAnswer('estimated', ['prompt_tokens' => 1_000_000, 'completion_tokens' => 500_000])),
        ]);

        $this->assertSame(0.0123, LlmRelay::chat('a')->costUsd);
        // 1M input tokens at US$ 1 + 0.5M output tokens at US$ 2 = US$ 2
        $this->assertEqualsWithDelta(2.0, LlmRelay::chat('b')->costUsd, 0.000001);
    }

    public function test_it_stops_calling_apis_when_the_daily_budget_is_reached(): void
    {
        config()->set('llm-relay.budget.daily_usd', 0.01);
        $this->app->forgetInstance(\Werneck\LlmRelay\Relay::class);
        LlmRelay::clearResolvedInstances();

        Http::fake(['primary.test/*' => Http::response($this->openAiAnswer('expensive', ['cost' => 0.02]))]);

        LlmRelay::chat('first');

        $this->expectException(BudgetExceeded::class);
        LlmRelay::chat('second');
    }

    public function test_it_throws_with_every_attempt_when_all_targets_fail(): void
    {
        Http::fake(['*' => Http::response('boom', 500)]);

        try {
            LlmRelay::chat('ping');
            $this->fail('Expected AllTargetsFailed.');
        } catch (AllTargetsFailed $e) {
            $this->assertSame('fast', $e->profile);
            $this->assertCount(3, $e->attempts);
            $this->assertStringContainsString('primary:model-one', $e->getMessage());
        }
    }

    public function test_an_empty_answer_counts_as_a_failure(): void
    {
        Http::fake([
            'primary.test/*' => Http::response($this->openAiAnswer('   ')),
            'backup.test/*' => Http::response($this->openAiAnswer('real answer')),
        ]);

        $this->assertSame('real answer', LlmRelay::chat('ping')->content);
    }

    public function test_gemini_driver_sends_system_instruction_and_keeps_the_key_out_of_the_url(): void
    {
        Http::fake(['gemini.test/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'Oi '], ['text' => 'do Gemini']]]]],
            'usageMetadata' => ['promptTokenCount' => 7, 'candidatesTokenCount' => 3],
        ])]);

        $response = LlmRelay::chat([
            ['role' => 'system', 'content' => 'Seja breve.'],
            ['role' => 'user', 'content' => 'Oi'],
        ], 'google');

        $this->assertSame('Oi do Gemini', $response->content);
        $this->assertSame(7, $response->promptTokens);

        Http::assertSent(function (Request $r) {
            return str_ends_with($r->url(), '/models/gemini-test:generateContent')
                && ! str_contains($r->url(), 'key-g')
                && $r->hasHeader('x-goog-api-key', 'key-g')
                && $r['systemInstruction']['parts'][0]['text'] === 'Seja breve.'
                && $r['contents'][0]['role'] === 'user';
        });
    }

    public function test_every_attempt_fires_an_event(): void
    {
        Event::fake([AttemptFinished::class]);
        Http::fake([
            'primary.test/*' => Http::response('down', 500),
            'backup.test/*' => Http::response($this->openAiAnswer('ok')),
        ]);

        LlmRelay::chat('ping');

        Event::assertDispatchedTimes(AttemptFinished::class, 3);
    }

    public function test_report_command_summarizes_calls_per_model(): void
    {
        Http::fake([
            'primary.test/*' => Http::response('down', 500),
            'backup.test/*' => Http::response($this->openAiAnswer('ok', ['cost' => 0.5])),
        ]);

        LlmRelay::chat('ping');
        LlmRelay::chat('ping');

        $this->artisan('llm-relay:report')
            ->expectsOutputToContain('backup:model-two')
            ->expectsOutputToContain('Cache hits: 1')
            ->expectsOutputToContain('Total cost: US$ 0.5000')
            ->assertSuccessful();
    }
}
