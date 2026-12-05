<?php

namespace Werneck\LlmRelay\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Werneck\LlmRelay\LlmRelayServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [LlmRelayServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');

        $app['config']->set('llm-relay.providers', [
            'primary' => ['driver' => 'openai', 'base_url' => 'https://primary.test/v1', 'keys' => ['key-a', 'key-b']],
            'backup' => ['driver' => 'openai', 'base_url' => 'https://backup.test/v1', 'keys' => ['key-c']],
            'gemini' => ['driver' => 'gemini', 'base_url' => 'https://gemini.test/v1beta', 'keys' => ['key-g']],
        ]);

        $app['config']->set('llm-relay.default_profile', 'fast');
        $app['config']->set('llm-relay.profiles', [
            'fast' => [
                ['provider' => 'primary', 'model' => 'model-one', 'timeout' => 5],
                ['provider' => 'backup', 'model' => 'model-two', 'timeout' => 5],
            ],
            'google' => [
                ['provider' => 'gemini', 'model' => 'gemini-test', 'timeout' => 5],
            ],
        ]);

        $app['config']->set('llm-relay.cache.ttl', 600);
        $app['config']->set('llm-relay.budget.daily_usd', null);
        $app['config']->set('llm-relay.prices', []);
    }

    protected function openAiAnswer(string $content, array $usage = []): array
    {
        return [
            'choices' => [['message' => ['role' => 'assistant', 'content' => $content]]],
            'usage' => $usage + ['prompt_tokens' => 10, 'completion_tokens' => 5],
        ];
    }
}
