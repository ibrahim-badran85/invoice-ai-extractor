<?php

return [
    /*
    | Which provider answers extraction requests. "fake" is deterministic and
    | needs no key, which is what the test suite and a fresh clone use.
    */
    'provider' => env('LLM_PROVIDER', 'fake'),

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
    ],

    'timeout_seconds' => (int) env('LLM_TIMEOUT_SECONDS', 30),
    'max_output_tokens' => (int) env('LLM_MAX_OUTPUT_TOKENS', 1200),

    /*
    | Prices in integer micro-dollars per million tokens, so cost arithmetic
    | never touches a float. 150000 micro-dollars = $0.15.
    */
    'pricing' => [
        'input_micros_per_million_tokens' => (int) env('LLM_PRICE_INPUT_MICROS_PER_MTOK', 150_000),
        'output_micros_per_million_tokens' => (int) env('LLM_PRICE_OUTPUT_MICROS_PER_MTOK', 600_000),
    ],

    /*
    | The per-document ceiling. The extractor refuses to start a call whose
    | worst-case cost would break it, and stops retrying when the next attempt
    | could not fit under it either.
    */
    'max_cost_per_document_micros' => (int) env('LLM_MAX_COST_PER_DOCUMENT_MICROS', 20_000),

    'uploads' => [
        'max_kb' => (int) env('MAX_UPLOAD_KB', 10_240),
        'disk' => env('UPLOAD_DISK', 'local'),
        'directory' => 'invoices',
    ],

    'rate_limit_per_minute' => (int) env('EXTRACT_RATE_LIMIT_PER_MINUTE', 10),
];
