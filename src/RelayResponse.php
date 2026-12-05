<?php

namespace Werneck\LlmRelay;

final class RelayResponse
{
    /**
     * @param  Attempt[]  $attempts  Every attempt made before this answer, including failures.
     */
    public function __construct(
        public readonly string $content,
        public readonly string $provider,
        public readonly string $model,
        public readonly int $promptTokens,
        public readonly int $completionTokens,
        public readonly int $latencyMs,
        public readonly ?float $costUsd,
        public readonly bool $cached = false,
        public readonly array $attempts = [],
    ) {}

    public function withCached(): self
    {
        return new self(
            $this->content, $this->provider, $this->model,
            $this->promptTokens, $this->completionTokens,
            0, 0.0, true, [],
        );
    }

    public function __toString(): string
    {
        return $this->content;
    }
}
