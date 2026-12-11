<?php

declare(strict_types=1);

/*
| Prembly connection settings. Every value comes from the consuming
| application's environment: this package ships no credentials. The secret
| key stays on the server; never commit it, log it or send it to an app.
*/

return [
    // Secret key from the Prembly dashboard: `live_sk_…` (live) or `test_sk_…`
    // (sandbox). Public keys (`…_pk_…`) are refused.
    'api_key' => env('PREMBLY_API_KEY', ''),

    // Sandbox and live share this host; the key decides which one answers.
    'base_url' => env('PREMBLY_BASE_URL', 'https://api.prembly.com'),

    // Whole-request timeout. Liveness and face matching are slow, and a
    // request that times out after being sent is never retried (it may
    // already have been processed and charged).
    'timeout_seconds' => (int) env('PREMBLY_TIMEOUT_SECONDS', 30),

    'connect_timeout_seconds' => (int) env('PREMBLY_CONNECT_TIMEOUT_SECONDS', 5),

    // HTTP attempts per verification, retries included (1 disables retries).
    // Only answers Prembly documents as not processed are retried.
    'max_attempts' => (int) env('PREMBLY_MAX_ATTEMPTS', 2),

    // The longest pause before a retry, including a 429's `wait_seconds`; a
    // longer requested wait ends the verification instead.
    'max_retry_wait_seconds' => (int) env('PREMBLY_MAX_RETRY_WAIT_SECONDS', 3),

    // Which NIN channel `verifyNin()` uses: `nin_level_2` or `nin_basic`.
    'nin_channel' => env('PREMBLY_NIN_CHANNEL', 'nin_level_2'),

    // Largest face image accepted, in bytes, before base64 encoding.
    'max_image_bytes' => (int) env('PREMBLY_MAX_IMAGE_BYTES', 8 * 1024 * 1024),

    // Optional label sent as `metadata.app` on every request, so one Prembly
    // organisation can tell its applications apart. Never personal data.
    'app_tag' => env('PREMBLY_APP_TAG'),
];
