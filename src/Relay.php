<?php

namespace Werneck\LlmRelay;

use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Events\Dispatcher;
use InvalidArgumentException;
use Werneck\LlmRelay\Drivers\Driver;
use Werneck\LlmRelay\Drivers\DriverException;
use Werneck\LlmRelay\Events\AttemptFinished;
use Werneck\LlmRelay\Exceptions\AllTargetsFailed;
use Werneck\LlmRelay\Exceptions\BudgetExceeded;

class Relay
{
    /**
     * @param  Closure(string $provider): Driver  $driverFactory
     */
    public function __construct(
        private array $config,
        private Closure $driverFactory,
        private KeyPool $keys,
        private Stats $stats,
        private CostCalculator $costs,
        private Cache $responseCache,
        private ?Dispatcher $events = null,
    ) {}

    /**
     * Send a chat to the first model of the profile that answers.
     *
     * @param  array<int, array{role: string, content: string}>|string  $messages  A string is sent as one user message.
     * @param  array{temperature?: float, max_tokens?: int, cache?: bool}  $options
     *
     * @throws AllTargetsFailed when every model and key failed
     * @throws BudgetExceeded when the daily budget was already reached
     */
    public function chat(array|string $messages, ?string $profile = null, array $options = []): RelayResponse
    {
        $messages = is_string($messages) ? [['role' => 'user', 'content' => $messages]] : $messages;
        $profile ??= $this->config['default_profile'] ?? 'fast';
        $targets = $this->targets($profile);
        $useCache = ($options['cache'] ?? true) && (int) ($this->config['cache']['ttl'] ?? 0) > 0;
        unset($options['cache']);

        $cacheKey = 'llm-relay:response:'.hash('sha256', json_encode([$profile, $messages, $options]));

        if ($useCache && ($cached = $this->responseCache->get($cacheKey)) instanceof RelayResponse) {
            $this->stats->recordCacheHit();

            return $cached->withCached();
        }

        $this->guardBudget();

        $attempts = [];

        foreach ($targets as $target) {
            $keys = $this->keys->available($target);

            if ($keys === []) {
                $attempts[] = new Attempt($target, Attempt::SKIPPED, error: 'no key available (missing or cooling down)');

                continue;
            }

            $driver = ($this->driverFactory)($target->provider);

            foreach ($keys as $keyId => $key) {
                $started = hrtime(true);

                try {
                    $result = $driver->send($target, $key, $messages, $options);
                } catch (DriverException $e) {
                    $status = $e->isRateLimit() ? Attempt::RATE_LIMITED : Attempt::ERROR;
                    $attempt = new Attempt($target, $status, $this->elapsedMs($started), $e->getMessage(), $keyId);
                    $attempts[] = $attempt;

                    $this->keys->coolDown(
                        $keyId,
                        $target,
                        (int) ($this->config['cooldown'][$e->isRateLimit() ? 'rate_limit' : 'error'] ?? 60),
                    );
                    $this->finish($attempt, $profile);

                    continue;
                }

                $latency = $this->elapsedMs($started);
                $cost = $result['cost'] ?? $this->costs->estimate($target->model, $result['prompt_tokens'], $result['completion_tokens']);
                $attempt = new Attempt($target, Attempt::SUCCESS, $latency, keyId: $keyId);
                $attempts[] = $attempt;

                $this->keys->markUsed($keyId);
                $this->finish($attempt, $profile, $result['prompt_tokens'], $result['completion_tokens'], $cost);

                $response = new RelayResponse(
                    content: $result['content'],
                    provider: $target->provider,
                    model: $target->model,
                    promptTokens: $result['prompt_tokens'],
                    completionTokens: $result['completion_tokens'],
                    latencyMs: $latency,
                    costUsd: $cost,
                    attempts: $attempts,
                );

                if ($useCache) {
                    $this->responseCache->put($cacheKey, $response, (int) $this->config['cache']['ttl']);
                }

                return $response;
            }
        }

        throw new AllTargetsFailed($profile, $attempts);
    }

    public function stats(): Stats
    {
        return $this->stats;
    }

    /**
     * @return Target[]
     */
    private function targets(string $profile): array
    {
        $chain = $this->config['profiles'][$profile] ?? null;

        if (! is_array($chain) || $chain === []) {
            throw new InvalidArgumentException("LLM relay profile [{$profile}] is not defined.");
        }

        return array_map(fn (array $target) => Target::fromArray($target), $chain);
    }

    private function guardBudget(): void
    {
        $limit = $this->config['budget']['daily_usd'] ?? null;

        if ($limit === null || $limit === '') {
            return;
        }

        $spent = $this->stats->spentToday();

        if ($spent >= (float) $limit) {
            throw new BudgetExceeded($spent, (float) $limit);
        }
    }

    private function finish(Attempt $attempt, string $profile, int $prompt = 0, int $completion = 0, ?float $cost = null): void
    {
        $this->stats->record($attempt, $prompt, $completion, $cost);
        $this->events?->dispatch(new AttemptFinished($attempt, $profile, $prompt, $completion, $cost));
    }

    private function elapsedMs(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}
