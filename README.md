# llm-relay

**LLM calls that don't go down, don't hang and don't blow the budget. For Laravel.**

Every LLM in production fails you in one of three ways: it goes down, it hangs, or it costs more than you expected. `llm-relay` puts the boring, proven controls in front of your model calls:

- **Fallback between models.** A profile is an ordered chain of models. If one fails, times out or answers empty, the next one takes over.
- **API key rotation.** Several keys per provider, least recently used first.
- **Cooldowns.** A failing key + model pair sits out for a while (longer for HTTP 429 rate limits) instead of being hammered.
- **Response cache.** The same question doesn't pay twice.
- **Cost tracking.** Cost per call, reported by the provider (OpenRouter) or estimated from your price table.
- **Daily budget cap.** When today's spend reaches the limit, calls stop before they hit the API.
- **Report.** `php artisan llm-relay:report` shows calls, failure rate, latency, tokens and cost per model.

It works with any OpenAI-compatible API (OpenAI, OpenRouter, NVIDIA, Groq, DeepSeek, Ollama, LM Studio, vLLM) and with Google Gemini's native API.

> Extracted from the LLM router behind [Raio-X de Vizinhança](https://raiox.werneck.dev.br), a neighborhood analysis product that chains several models and public data sources.

## Installation

```bash
composer require viniciuswerneck/llm-relay
php artisan vendor:publish --tag=llm-relay-config
```

Add your keys to `.env` (comma-separated when you have more than one):

```dotenv
OPENROUTER_KEYS=sk-or-first,sk-or-second
NVIDIA_KEYS=nvapi-...
GROQ_KEYS=gsk_...
GEMINI_KEYS=AIza...

# Optional
LLM_RELAY_DAILY_BUDGET_USD=5
LLM_RELAY_CACHE_TTL=21600
```

## Usage

```php
use Werneck\LlmRelay\Facades\LlmRelay;

$response = LlmRelay::chat('Summarize this neighborhood in two sentences: ...');

echo $response->content;      // the answer
echo $response->model;        // which model answered
echo $response->latencyMs;    // how long it took
echo $response->costUsd;      // what it cost (null if unknown)
```

With a system prompt, a profile and options:

```php
$response = LlmRelay::chat([
    ['role' => 'system', 'content' => 'You are a concise analyst.'],
    ['role' => 'user', 'content' => $question],
], profile: 'reasoning', options: ['temperature' => 0.2, 'max_tokens' => 800]);
```

Skip the cache for one call with `options: ['cache' => false]`.

### When everything fails

```php
use Werneck\LlmRelay\Exceptions\AllTargetsFailed;
use Werneck\LlmRelay\Exceptions\BudgetExceeded;

try {
    $response = LlmRelay::chat($prompt);
} catch (BudgetExceeded $e) {
    // Today's budget is spent. $e->spentUsd, $e->limitUsd
} catch (AllTargetsFailed $e) {
    // Every model and every key failed. $e->attempts tells you what happened.
}
```

## Profiles

A profile is the order in which models are tried. Edit them in `config/llm-relay.php`:

```php
'profiles' => [
    'fast' => [
        ['provider' => 'nvidia', 'model' => 'nvidia/nemotron-3.5-lightning-30b-a3b', 'timeout' => 20],
        ['provider' => 'openrouter', 'model' => 'google/gemini-2.5-flash-lite', 'timeout' => 20],
        ['provider' => 'groq', 'model' => 'llama-3.3-70b-versatile', 'timeout' => 20],
        ['provider' => 'gemini', 'model' => 'gemini-2.5-flash', 'timeout' => 30],
    ],
],
```

For each model, every available key of its provider is tried before moving to the next model.

Model names change often. Check each provider's catalog (for NVIDIA: `GET https://integrate.api.nvidia.com/v1/models`) before you fill in a profile, and read the provider's terms: some free tiers are meant for development, not production.

## Costs

OpenRouter reports the cost of each call, and `llm-relay` uses it. For other providers, fill in the price table (US dollars per 1 million tokens) with the current prices of the models you use:

```php
'prices' => [
    'llama-3.3-70b-versatile' => ['input' => 0.00, 'output' => 0.00],
],
```

Models without a price get `costUsd = null` and do not count towards the daily budget.

## Report

```bash
php artisan llm-relay:report --days=7
```

```
+------------------------------------------+-------+----------+-------------+--------+-------------+
| Model                                    | Calls | Failures | Avg latency | Tokens | Cost        |
+------------------------------------------+-------+----------+-------------+--------+-------------+
| openrouter:google/gemini-2.5-flash-lite  | 412   | 2.4%     | 1840 ms     | 391,204| US$ 0.0712  |
| groq:llama-3.3-70b-versatile             | 10    | 0%       | 650 ms      | 8,120  | US$ 0.0000  |
+------------------------------------------+-------+----------+-------------+--------+-------------+
Period: 7 day(s) · Cache hits: 133 · Total cost: US$ 0.0712
```

*(Example output.)*

Statistics live in your cache store for 30 days. For exact accounting, listen to the `AttemptFinished` event, fired after every call:

```php
use Werneck\LlmRelay\Events\AttemptFinished;

Event::listen(function (AttemptFinished $event) {
    // $event->attempt->target->label(), ->status, ->latencyMs, ->error
    // $event->promptTokens, $event->completionTokens, $event->costUsd
});
```

## Security notes

- API keys are never written to the cache: keys are identified by a short hash.
- The Gemini key travels in the `x-goog-api-key` header, not in the URL, so it does not end up in access logs.

## Testing

```bash
composer test
```

The tests fake every HTTP call; no API key is needed.

## License

MIT. Made by [Vinicius T. Werneck](https://lab.werneck.dev.br).
