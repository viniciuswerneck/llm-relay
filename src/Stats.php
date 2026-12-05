<?php

namespace Werneck\LlmRelay;

use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Daily aggregates per model: calls, failures, latency, tokens and cost.
 * Kept in the cache for 30 days. Good enough for a dashboard and for the
 * daily budget; for exact accounting, listen to the AttemptFinished event.
 */
class Stats
{
    private const TTL_DAYS = 30;

    public function __construct(private Cache $cache) {}

    public function record(Attempt $attempt, int $promptTokens = 0, int $completionTokens = 0, ?float $cost = null): void
    {
        if ($attempt->status === Attempt::SKIPPED) {
            return;
        }

        $key = $this->key(date('Y-m-d'));
        $day = $this->cache->get($key, []);
        $label = $attempt->target->label();

        $row = $day[$label] ?? [
            'calls' => 0, 'failures' => 0, 'latency_ms' => 0,
            'prompt_tokens' => 0, 'completion_tokens' => 0, 'cost_usd' => 0.0,
        ];

        $row['calls']++;
        $row['failures'] += $attempt->failed() ? 1 : 0;
        $row['latency_ms'] += $attempt->failed() ? 0 : $attempt->latencyMs;
        $row['prompt_tokens'] += $promptTokens;
        $row['completion_tokens'] += $completionTokens;
        $row['cost_usd'] += $cost ?? 0.0;

        $day[$label] = $row;
        $this->cache->put($key, $day, now()->addDays(self::TTL_DAYS));
    }

    public function recordCacheHit(): void
    {
        $key = $this->key(date('Y-m-d')).':cache-hits';
        $this->cache->put($key, (int) $this->cache->get($key, 0) + 1, now()->addDays(self::TTL_DAYS));
    }

    /**
     * @return array<string, array<string, array>> date => [label => row]
     */
    public function days(int $count): array
    {
        $result = [];

        for ($i = 0; $i < $count; $i++) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $result[$date] = $this->cache->get($this->key($date), []);
        }

        return $result;
    }

    public function cacheHits(string $date): int
    {
        return (int) $this->cache->get($this->key($date).':cache-hits', 0);
    }

    public function spentToday(): float
    {
        return array_sum(array_column($this->cache->get($this->key(date('Y-m-d')), []), 'cost_usd'));
    }

    private function key(string $date): string
    {
        return "llm-relay:stats:{$date}";
    }
}
