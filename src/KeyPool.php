<?php

namespace Werneck\LlmRelay;

use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Rotates API keys (least recently used first) and keeps failing
 * key + model pairs out of the rotation for a while.
 *
 * Keys are never stored in the cache: only a short hash identifies them.
 */
class KeyPool
{
    public function __construct(
        private Cache $cache,
        private array $providers,
    ) {}

    /**
     * Keys of the provider that are not cooling down for this model,
     * least recently used first.
     *
     * @return array<string, string> keyId => key
     */
    public function available(Target $target): array
    {
        $keys = [];

        foreach ($this->providers[$target->provider]['keys'] ?? [] as $key) {
            $key = trim((string) $key);

            if ($key === '') {
                continue;
            }

            $id = self::id($key);

            if (! $this->cache->has($this->cooldownKey($id, $target))) {
                $keys[$id] = $key;
            }
        }

        uksort($keys, fn ($a, $b) => $this->lastUsed($a) <=> $this->lastUsed($b));

        return $keys;
    }

    public function markUsed(string $keyId): void
    {
        $this->cache->forever("llm-relay:last-used:{$keyId}", microtime(true));
    }

    public function coolDown(string $keyId, Target $target, int $seconds): void
    {
        if ($seconds > 0) {
            $this->cache->put($this->cooldownKey($keyId, $target), true, $seconds);
        }
    }

    public static function id(string $key): string
    {
        return substr(hash('sha256', $key), 0, 12);
    }

    private function lastUsed(string $keyId): float
    {
        return (float) $this->cache->get("llm-relay:last-used:{$keyId}", 0);
    }

    private function cooldownKey(string $keyId, Target $target): string
    {
        return 'llm-relay:cooldown:'.$keyId.':'.md5($target->label());
    }
}
