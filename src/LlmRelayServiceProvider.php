<?php

namespace Werneck\LlmRelay;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Werneck\LlmRelay\Console\ReportCommand;
use Werneck\LlmRelay\Drivers\GeminiDriver;
use Werneck\LlmRelay\Drivers\OpenAiCompatibleDriver;

class LlmRelayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/llm-relay.php', 'llm-relay');

        $this->app->singleton(Relay::class, function ($app) {
            $config = $app['config']->get('llm-relay');
            $cache = $app->make(CacheFactory::class)->store($config['cache']['store'] ?? null);
            $http = $app->make(Http::class);

            $driverFactory = function (string $provider) use ($config, $http) {
                $settings = $config['providers'][$provider]
                    ?? throw new InvalidArgumentException("LLM relay provider [{$provider}] is not configured.");

                return match ($settings['driver'] ?? 'openai') {
                    'openai' => new OpenAiCompatibleDriver($http, $settings['base_url']),
                    'gemini' => new GeminiDriver($http, $settings['base_url']),
                    default => throw new InvalidArgumentException("Unknown LLM relay driver [{$settings['driver']}]."),
                };
            };

            return new Relay(
                config: $config,
                driverFactory: $driverFactory,
                keys: new KeyPool($cache, $config['providers']),
                stats: new Stats($cache),
                costs: new CostCalculator($config['prices'] ?? []),
                responseCache: $cache,
                events: $app['events'],
            );
        });

        $this->app->alias(Relay::class, 'llm-relay');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/llm-relay.php' => config_path('llm-relay.php'),
            ], 'llm-relay-config');

            $this->commands([ReportCommand::class]);
        }
    }
}
