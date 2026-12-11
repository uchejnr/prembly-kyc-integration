<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PremblyKyc\Credentials;
use PremblyKyc\Exception\InvalidConfiguration;
use SensitiveParameterValue;

final class CredentialsTest extends TestCase
{
    public function test_the_environment_comes_from_the_key_prefix(): void
    {
        $this->assertTrue(Credentials::fromSecretKey('live_sk_abc123')->isLive());
        $this->assertFalse(Credentials::fromSecretKey('test_sk_abc123')->isLive());
    }

    public function test_the_key_is_sent_only_as_the_documented_header(): void
    {
        $this->assertSame(['X-API-Key' => 'test_sk_abc123'], Credentials::fromSecretKey('  test_sk_abc123 ')->headers());
    }

    /** @return array<string, array{string, string}> */
    public static function refused(): array
    {
        return [
            'empty' => ['', 'not set'],
            'blank' => ['   ', 'not set'],
            'live public key' => ['live_pk_abc123', 'secret key'],
            'test public key' => ['test_pk_abc123', 'secret key'],
            'no prefix' => ['abc123', 'secret key'],
            'upper-case prefix' => ['LIVE_SK_abc123', 'secret key'],
            'header injection' => ["live_sk_abc\r\nX-Other: 1", 'unexpected characters'],
            'inner space' => ['live_sk_abc 123', 'unexpected characters'],
        ];
    }

    #[DataProvider('refused')]
    public function test_unusable_keys_are_refused_without_echoing_them(string $key, string $reason): void
    {
        try {
            Credentials::fromSecretKey($key);
            $this->fail('An unusable key was accepted.');
        } catch (InvalidConfiguration $exception) {
            $this->assertStringContainsString($reason, $exception->getMessage());
            if (trim($key) !== '') {
                $this->assertStringNotContainsString(trim($key), $exception->getMessage());
            }
            // The package's own frame hides the key (the test runner's frames show its own data).
            $frame = $exception->getTrace()[0];
            $this->assertSame('fromSecretKey', $frame['function']);
            if (isset($frame['args'])) { // absent when zend.exception_ignore_args is On
                $this->assertInstanceOf(SensitiveParameterValue::class, $frame['args'][0]);
            }
        }
    }

    public function test_the_key_is_hidden_from_debug_output(): void
    {
        $credentials = Credentials::fromSecretKey('live_sk_supersecret999');

        $dumped = print_r($credentials, true);
        ob_start();
        var_dump($credentials);
        $dumped .= (string) ob_get_clean();

        $this->assertStringNotContainsString('supersecret999', $dumped);
        $this->assertSame(['environment' => 'live', 'key' => '[redacted]'], $credentials->__debugInfo());
    }

    public function test_the_key_cannot_be_serialised(): void
    {
        $this->expectException(InvalidConfiguration::class);
        serialize(Credentials::fromSecretKey('live_sk_supersecret999'));
    }

    public function test_the_key_is_not_exposed_by_json_encoding(): void
    {
        $this->assertSame('{}', json_encode(Credentials::fromSecretKey('live_sk_supersecret999')));
    }
}
