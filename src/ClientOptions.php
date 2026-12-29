<?php

declare(strict_types=1);

namespace PremblyKyc;

use PremblyKyc\Exception\InvalidConfiguration;

final readonly class ClientOptions
{
    public const string OFFICIAL_BASE_URL = 'https://api.prembly.com';

    public const array BVN_CHANNELS = ['bvn_basic', 'bvn'];

    public const array NIN_CHANNELS = ['nin_level_2', 'nin_basic'];

    private const int MAX_TIMEOUT_SECONDS = 120;

    private const int MAX_ATTEMPTS = 3;

    private const int MAX_RETRY_WAIT_SECONDS = 10;

    public string $baseUrl;

    public function __construct(
        string $baseUrl = self::OFFICIAL_BASE_URL,
        public int $timeoutSeconds = 30,
        public int $connectTimeoutSeconds = 5,
        public int $maxAttempts = 2,
        public int $maxRetryWaitSeconds = 3,
        public string $ninChannel = 'nin_level_2',
        public int $maxImageBytes = 8 * 1024 * 1024,
        public ?string $appTag = null,
        public string $bvnChannel = 'bvn_basic',
    ) {
        $url = rtrim(trim($baseUrl), '/');
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? null) !== 'https' || ($parts['host'] ?? '') === ''
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new InvalidConfiguration('The Prembly base URL must be a plain https:// URL.');
        }
        $this->baseUrl = $url;
        if ($timeoutSeconds < 1 || $timeoutSeconds > self::MAX_TIMEOUT_SECONDS) {
            throw new InvalidConfiguration('The Prembly timeout must be between 1 and 120 seconds.');
        }
        if ($connectTimeoutSeconds < 1 || $connectTimeoutSeconds > $timeoutSeconds) {
            throw new InvalidConfiguration('The Prembly connect timeout must be between 1 second and the timeout.');
        }
        if ($maxAttempts < 1 || $maxAttempts > self::MAX_ATTEMPTS) {
            throw new InvalidConfiguration('Prembly attempts must be between 1 and 3.');
        }
        if ($maxRetryWaitSeconds < 0 || $maxRetryWaitSeconds > self::MAX_RETRY_WAIT_SECONDS) {
            throw new InvalidConfiguration('The Prembly retry wait must be between 0 and 10 seconds.');
        }
        if (! in_array($bvnChannel, self::BVN_CHANNELS, true)) {
            throw new InvalidConfiguration('The Prembly BVN channel must be bvn_basic or bvn.');
        }
        if (! in_array($ninChannel, self::NIN_CHANNELS, true)) {
            throw new InvalidConfiguration('The Prembly NIN channel must be nin_level_2 or nin_basic.');
        }
        if ($maxImageBytes < 1) {
            throw new InvalidConfiguration('The Prembly image size limit must be positive.');
        }
        if ($appTag !== null && $appTag !== '' && preg_match('/\A[A-Za-z0-9_.\-]{1,50}\z/', $appTag) !== 1) {
            throw new InvalidConfiguration('The Prembly app tag must be 1-50 letters, digits, dashes, dots or underscores.');
        }
    }

    /** @param  array<array-key, mixed>  $config */
    public static function fromConfig(array $config): self
    {
        $tag = $config['app_tag'] ?? null;

        return new self(
            baseUrl: self::string($config, 'base_url', self::OFFICIAL_BASE_URL),
            timeoutSeconds: self::int($config, 'timeout_seconds', 30),
            connectTimeoutSeconds: self::int($config, 'connect_timeout_seconds', 5),
            maxAttempts: self::int($config, 'max_attempts', 2),
            maxRetryWaitSeconds: self::int($config, 'max_retry_wait_seconds', 3),
            ninChannel: self::string($config, 'nin_channel', 'nin_level_2'),
            maxImageBytes: self::int($config, 'max_image_bytes', 8 * 1024 * 1024),
            appTag: is_string($tag) && $tag !== '' ? $tag : null,
            bvnChannel: self::string($config, 'bvn_channel', 'bvn_basic'),
        );
    }

    public function usesOfficialHost(): bool
    {
        return $this->baseUrl === self::OFFICIAL_BASE_URL;
    }

    /** @param  array<array-key, mixed>  $config */
    private static function string(array $config, string $key, string $default): string
    {
        $value = $config[$key] ?? $default;

        return is_string($value) ? $value : throw new InvalidConfiguration("The Prembly setting {$key} must be text.");
    }

    /** @param  array<array-key, mixed>  $config */
    private static function int(array $config, string $key, int $default): int
    {
        $value = $config[$key] ?? $default;

        return match (true) {
            is_int($value) => $value,
            is_string($value) && preg_match('/\A[0-9]+\z/', $value) === 1 => (int) $value,
            default => throw new InvalidConfiguration("The Prembly setting {$key} must be a whole number."),
        };
    }
}
