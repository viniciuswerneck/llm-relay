<?php

namespace Werneck\LlmRelay;

/**
 * The outcome of one call to one model with one key.
 */
final class Attempt
{
    public const SUCCESS = 'success';

    public const ERROR = 'error';

    public const RATE_LIMITED = 'rate_limited';

    public const SKIPPED = 'skipped';

    public function __construct(
        public readonly Target $target,
        public readonly string $status,
        public readonly int $latencyMs = 0,
        public readonly ?string $error = null,
        public readonly ?string $keyId = null,
    ) {}

    public function failed(): bool
    {
        return $this->status !== self::SUCCESS;
    }
}
