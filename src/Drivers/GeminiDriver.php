<?php

namespace Werneck\LlmRelay\Drivers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Werneck\LlmRelay\Target;

/**
 * Google Gemini native API (generateContent).
 */
class GeminiDriver implements Driver
{
    public function __construct(private Http $http, private string $baseUrl) {}

    public function send(Target $target, string $apiKey, array $messages, array $options = []): array
    {
        $contents = [];
        $system = [];

        foreach ($messages as $message) {
            if ($message['role'] === 'system') {
                $system[] = ['text' => $message['content']];

                continue;
            }

            $contents[] = [
                'role' => $message['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $message['content']]],
            ];
        }

        $payload = ['contents' => $contents];

        if ($system !== []) {
            $payload['systemInstruction'] = ['parts' => $system];
        }

        $generation = array_filter([
            'temperature' => $options['temperature'] ?? null,
            'maxOutputTokens' => $options['max_tokens'] ?? null,
        ], fn ($value) => $value !== null);

        if ($generation !== []) {
            $payload['generationConfig'] = $generation;
        }

        $url = rtrim($this->baseUrl, '/')."/models/{$target->model}:generateContent";

        try {
            // The key goes in a header, never in the URL, so it does not leak into logs.
            $response = $this->http
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->acceptJson()
                ->timeout($target->timeout)
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            throw new DriverException('Connection failed: '.$e->getMessage());
        }

        if ($response->failed()) {
            throw new DriverException(
                "HTTP {$response->status()}: ".mb_substr($response->body(), 0, 300),
                $response->status(),
            );
        }

        $parts = $response->json('candidates.0.content.parts', []);
        $content = implode('', array_map(fn ($part) => $part['text'] ?? '', is_array($parts) ? $parts : []));

        if (trim($content) === '') {
            throw new DriverException('Empty response from model.');
        }

        return [
            'content' => $content,
            'prompt_tokens' => (int) $response->json('usageMetadata.promptTokenCount', 0),
            'completion_tokens' => (int) $response->json('usageMetadata.candidatesTokenCount', 0),
            'cost' => null,
        ];
    }
}
