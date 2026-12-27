<?php

/*
 * Laravel's defaults, plus the AI Catalog, so browser-based MCP clients pass the preflight that If-None-Match
 * causes. Leave exposed_headers empty: a value here replaces the headers a response exposes itself (x402, ETag).
 */
return [
    'paths' => ['api/*', 'sanctum/csrf-cookie', '.well-known/ai-catalog.json'],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,
];
