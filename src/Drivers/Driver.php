<?php

namespace Werneck\LlmRelay\Drivers;

use Werneck\LlmRelay\Target;

interface Driver
{
    /**
     * Send a chat request and return the normalized result.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array{temperature?: float, max_tokens?: int}  $options
     * @return array{content: string, prompt_tokens: int, completion_tokens: int, cost: ?float}
     *
     * @throws DriverException
     */
    public function send(Target $target, string $apiKey, array $messages, array $options = []): array;
}
