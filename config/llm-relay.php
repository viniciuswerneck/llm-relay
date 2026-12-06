<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Providers
    |--------------------------------------------------------------------------
    |
    | Each provider has a driver ("openai" for any OpenAI-compatible API, or
    | "gemini" for Google's native API) and one or more API keys. When a
    | provider has several keys, the relay rotates between them, using the
    | least recently used key first.
    |
    | Keys are read from comma-separated environment variables, e.g.
    | OPENROUTER_KEYS="sk-or-1,sk-or-2".
    |
    */

    'providers' => [
        'openrouter' => [
            'driver' => 'openai',
            'base_url' => 'https://openrouter.ai/api/v1',
            'keys' => array_filter(explode(',', (string) env('OPENROUTER_KEYS', ''))),
        ],
        'nvidia' => [
            'driver' => 'openai',
            'base_url' => 'https://integrate.api.nvidia.com/v1',
            'keys' => array_filter(explode(',', (string) env('NVIDIA_KEYS', ''))),
        ],
        'groq' => [
            'driver' => 'openai',
            'base_url' => 'https://api.groq.com/openai/v1',
            'keys' => array_filter(explode(',', (string) env('GROQ_KEYS', ''))),
        ],
        'deepseek' => [
            'driver' => 'openai',
            'base_url' => 'https://api.deepseek.com/v1',
            'keys' => array_filter(explode(',', (string) env('DEEPSEEK_KEYS', ''))),
        ],
        'openai' => [
            'driver' => 'openai',
            'base_url' => 'https://api.openai.com/v1',
            'keys' => array_filter(explode(',', (string) env('OPENAI_KEYS', ''))),
        ],
        'ollama' => [
            'driver' => 'openai',
            'base_url' => env('OLLAMA_BASE_URL', 'http://localhost:11434/v1'),
            'keys' => ['ollama'],
        ],
        'gemini' => [
            'driver' => 'gemini',
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'keys' => array_filter(explode(',', (string) env('GEMINI_KEYS', ''))),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Profiles
    |--------------------------------------------------------------------------
    |
    | A profile is an ordered chain of targets. The relay tries the first
    | target with every available key, then moves to the next target, until
    | one answers. Timeouts are in seconds.
    |
    */

    'default_profile' => 'fast',

    'profiles' => [
        'fast' => [
            ['provider' => 'nvidia', 'model' => 'nvidia/nemotron-3.5-lightning-30b-a3b', 'timeout' => 20],
            ['provider' => 'openrouter', 'model' => 'google/gemini-3.5-flash-lite', 'timeout' => 20],
            ['provider' => 'groq', 'model' => 'llama-3.3-70b-versatile', 'timeout' => 20],
        ],
        'reasoning' => [
            ['provider' => 'nvidia', 'model' => 'nvidia/nemotron-3-ultra-550b-a55b', 'timeout' => 90],
            ['provider' => 'openrouter', 'model' => 'google/gemini-3.8-flash', 'timeout' => 60],
            ['provider' => 'deepseek', 'model' => 'deepseek-chat', 'timeout' => 60],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cooldowns
    |--------------------------------------------------------------------------
    |
    | When a key + model pair fails, it is skipped for a while. Rate limits
    | (HTTP 429) get a longer pause than other errors. Seconds.
    |
    */

    'cooldown' => [
        'error' => 60,
        'rate_limit' => 300,
    ],

    /*
    |--------------------------------------------------------------------------
    | Response cache
    |--------------------------------------------------------------------------
    |
    | Identical requests (same profile, messages and options) are answered
    | from the cache and cost nothing. Set ttl to 0 to disable.
    |
    */

    'cache' => [
        'store' => env('LLM_RELAY_CACHE_STORE'),
        'ttl' => (int) env('LLM_RELAY_CACHE_TTL', 21600),
    ],

    /*
    |--------------------------------------------------------------------------
    | Daily budget
    |--------------------------------------------------------------------------
    |
    | Maximum spend per day, in US dollars. When it is reached, new calls
    | throw BudgetExceeded instead of hitting the APIs. Null disables it.
    | Only calls with a known cost count towards the budget.
    |
    */

    'budget' => [
        'daily_usd' => env('LLM_RELAY_DAILY_BUDGET_USD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Prices
    |--------------------------------------------------------------------------
    |
    | US dollars per 1 million tokens, used to estimate the cost of each call
    | when the provider does not report it (OpenRouter reports it). Fill in
    | the current prices of the models you use; unknown models cost null.
    |
    | 'llama-3.3-70b-versatile' => ['input' => 0.00, 'output' => 0.00],
    |
    */

    'prices' => [],

];
