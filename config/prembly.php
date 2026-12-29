<?php

declare(strict_types=1);

return [
    // A secret key (live_sk_… or test_sk_…). Keep it in the server's .env only.
    'api_key' => env('PREMBLY_API_KEY', ''),

    // Sandbox and live share this host; the key decides which one answers.
    'base_url' => env('PREMBLY_BASE_URL', 'https://api.prembly.com'),

    'timeout_seconds' => env('PREMBLY_TIMEOUT_SECONDS', 30),
    'connect_timeout_seconds' => env('PREMBLY_CONNECT_TIMEOUT_SECONDS', 5),

    // Only requests Prembly documents as not processed are retried.
    'max_attempts' => env('PREMBLY_MAX_ATTEMPTS', 2),
    'max_retry_wait_seconds' => env('PREMBLY_MAX_RETRY_WAIT_SECONDS', 3),

    // bvn_basic, or bvn (the standard check: the full record, of which only the
    // names, date of birth and watchlist flag are read)
    'bvn_channel' => env('PREMBLY_BVN_CHANNEL', 'bvn_basic'),

    // nin_level_2 or nin_basic
    'nin_channel' => env('PREMBLY_NIN_CHANNEL', 'nin_level_2'),

    'max_image_bytes' => env('PREMBLY_MAX_IMAGE_BYTES', 8 * 1024 * 1024),

    // Sent as metadata.app so applications sharing an account can be told apart.
    'app_tag' => env('PREMBLY_APP_TAG'),
];
