<?php

namespace Werneck\LlmRelay\Drivers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Werneck\LlmRelay\Target;

/**
 * Any API that speaks the OpenAI chat completions format:
 * OpenAI, OpenRouter, Groq, DeepSeek, Ollama, LM Studio, vLLM...
 */
class OpenAiCompatibleDriver implements Driver
{
    public function __construct(private Http $http, private string $baseUrl) {}

    public function send(Target $target, string $apiKey, array $messages, array $options = []): array
    {
        $payload = array_filter([
            'model' => $target->model,
            'messages' => $messages,
            'temperature' => $options['temperature'] ?? null,
            'max_tokens' => $options['max_tokens'] ?? null,
        ], fn ($value) => $value !== null);

        try {
            $response = $this->http
                ->withToken($apiKey)
                ->acceptJson()
                ->timeout($target->timeout)
                ->post(rtrim($this->baseUrl, '/').'/chat/completions', $payload);
        } catch (ConnectionException $e) {
            throw new DriverException('Connection failed: '.$e->getMessage());
        }

        if ($response->failed()) {
            throw new DriverException(
                "HTTP {$response->status()}: ".mb_substr($response->body(), 0, 300),
                $response->status(),
            );
        }

        $content = $response->json('choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            throw new DriverException('Empty response from model.');
        }

        $cost = $response->json('usage.cost');

        return [
            'content' => $content,
            'prompt_tokens' => (int) $response->json('usage.prompt_tokens', 0),
            'completion_tokens' => (int) $response->json('usage.completion_tokens', 0),
            'cost' => is_numeric($cost) ? (float) $cost : null,
        ];
    }
}
