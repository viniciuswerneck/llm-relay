<?php

namespace Werneck\LlmRelay;

/**
 * One step of a profile chain: a model on a provider.
 */
final class Target
{
    public function __construct(
        public readonly string $provider,
        public readonly string $model,
        public readonly int $timeout = 30,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            provider: (string) $data['provider'],
            model: (string) $data['model'],
            timeout: (int) ($data['timeout'] ?? 30),
        );
    }

    public function label(): string
    {
        return "{$this->provider}:{$this->model}";
    }
}
