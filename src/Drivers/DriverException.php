<?php

namespace Werneck\LlmRelay\Drivers;

use RuntimeException;

class DriverException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }

    public function isRateLimit(): bool
    {
        return $this->status === 429;
    }
}
