<?php

declare(strict_types=1);

namespace PremblyKyc;

use PremblyKyc\Exception\InvalidConfiguration;
use SensitiveParameter;

/**
 * The secret key, held so that it can't leak by accident: it is hidden from
 * stack traces, var_dump/print_r and serialisation, and no message ever
 * includes it. Only secret keys are accepted (`live_sk_` or `test_sk_`);
 * public keys belong to client SDKs and Prembly's API refuses them.
 */
final class Credentials
{
    private const string LIVE_PREFIX = 'live_sk_';

    private const string TEST_PREFIX = 'test_sk_';

    private function __construct(#[SensitiveParameter] private readonly string $secretKey) {}

    public static function fromSecretKey(#[SensitiveParameter] string $secretKey): self
    {
        $key = trim($secretKey);
        if ($key === '') {
            throw new InvalidConfiguration('The Prembly secret key is not set (PREMBLY_API_KEY).');
        }
        if (! str_starts_with($key, self::LIVE_PREFIX) && ! str_starts_with($key, self::TEST_PREFIX)) {
            throw new InvalidConfiguration('The Prembly key must be a secret key (live_sk_… or test_sk_…); public keys are for client SDKs only.');
        }
        if (preg_match('/\A[A-Za-z0-9_\-]+\z/', $key) !== 1) {
            throw new InvalidConfiguration('The Prembly secret key contains unexpected characters.');
        }

        return new self($key);
    }

    /** Whether the key is a live key, so requests reach real identity registries. */
    public function isLive(): bool
    {
        return str_starts_with($this->secretKey, self::LIVE_PREFIX);
    }

    /** @return array{'X-API-Key': string} */
    public function headers(): array
    {
        return ['X-API-Key' => $this->secretKey];
    }

    /** @return array{environment: string, key: string} */
    public function __debugInfo(): array
    {
        return ['environment' => $this->isLive() ? 'live' : 'sandbox', 'key' => '[redacted]'];
    }

    /** @return array<never, never> */
    public function __serialize(): array
    {
        throw new InvalidConfiguration('Prembly credentials cannot be serialised.');
    }
}
