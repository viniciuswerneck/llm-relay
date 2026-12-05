<?php

namespace Werneck\LlmRelay\Events;

use Werneck\LlmRelay\Attempt;

/**
 * Fired after every call to a model, successful or not.
 * Listen to it to log calls in your own database or monitoring.
 */
class AttemptFinished
{
    public function __construct(
        public readonly Attempt $attempt,
        public readonly string $profile,
        public readonly int $promptTokens = 0,
        public readonly int $completionTokens = 0,
        public readonly ?float $costUsd = null,
    ) {}
}
