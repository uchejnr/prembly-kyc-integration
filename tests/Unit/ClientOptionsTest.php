<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PremblyKyc\ClientOptions;
use PremblyKyc\Exception\InvalidConfiguration;

final class ClientOptionsTest extends TestCase
{
    public function test_the_defaults_are_the_documented_ones(): void
    {
        $options = new ClientOptions;

        $this->assertSame('https://api.prembly.com', $options->baseUrl);
        $this->assertTrue($options->usesOfficialHost());
        $this->assertSame(30, $options->timeoutSeconds);
        $this->assertSame(5, $options->connectTimeoutSeconds);
        $this->assertSame(2, $options->maxAttempts);
        $this->assertSame(3, $options->maxRetryWaitSeconds);
        $this->assertSame('bvn_basic', $options->bvnChannel);
        $this->assertSame('nin_level_2', $options->ninChannel);
        $this->assertSame(8 * 1024 * 1024, $options->maxImageBytes);
        $this->assertNull($options->appTag);
    }

    public function test_config_values_from_the_environment_are_read_as_whole_numbers(): void
    {
        $options = ClientOptions::fromConfig([
            'base_url' => 'https://api.prembly.com/',
            'timeout_seconds' => '45',
            'connect_timeout_seconds' => '3',
            'max_attempts' => 1,
            'max_retry_wait_seconds' => '0',
            'bvn_channel' => 'bvn',
            'nin_channel' => 'nin_basic',
            'max_image_bytes' => '1048576',
            'app_tag' => 'other-app',
        ]);

        $this->assertSame('https://api.prembly.com', $options->baseUrl, 'A trailing slash is removed.');
        $this->assertTrue($options->usesOfficialHost());
        $this->assertSame(45, $options->timeoutSeconds);
        $this->assertSame(3, $options->connectTimeoutSeconds);
        $this->assertSame(1, $options->maxAttempts);
        $this->assertSame(0, $options->maxRetryWaitSeconds);
        $this->assertSame('bvn', $options->bvnChannel);
        $this->assertSame('nin_basic', $options->ninChannel);
        $this->assertSame(1048576, $options->maxImageBytes);
        $this->assertSame('other-app', $options->appTag);
    }

    public function test_an_empty_or_missing_config_uses_the_defaults(): void
    {
        $this->assertEquals(new ClientOptions, ClientOptions::fromConfig([]));
        $this->assertNull(ClientOptions::fromConfig(['app_tag' => ''])->appTag);
    }

    public function test_another_host_is_allowed_but_reported(): void
    {
        $this->assertFalse((new ClientOptions(baseUrl: 'https://proxy.internal.example'))->usesOfficialHost());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function invalid(): array
    {
        return [
            'plain http' => [['base_url' => 'http://api.prembly.com']],
            'no scheme' => [['base_url' => 'api.prembly.com']],
            'credentials in URL' => [['base_url' => 'https://user:pass@api.prembly.com']],
            'query string' => [['base_url' => 'https://api.prembly.com?x=1']],
            'fragment' => [['base_url' => 'https://api.prembly.com#x']],
            'zero timeout' => [['timeout_seconds' => 0]],
            'timeout too long' => [['timeout_seconds' => 121]],
            'connect timeout above timeout' => [['timeout_seconds' => 5, 'connect_timeout_seconds' => 6]],
            'no attempts' => [['max_attempts' => 0]],
            'too many attempts' => [['max_attempts' => 4]],
            'negative retry wait' => [['max_retry_wait_seconds' => '-1']],
            'retry wait too long' => [['max_retry_wait_seconds' => 11]],
            'unknown BVN channel' => [['bvn_channel' => 'bvn_premium']],
            'unknown NIN channel' => [['nin_channel' => 'nin']],
            'zero image limit' => [['max_image_bytes' => 0]],
            'app tag with a space' => [['app_tag' => 'my app']],
            'non-numeric number' => [['timeout_seconds' => 'thirty']],
            'decimal number' => [['timeout_seconds' => '30.5']],
            'non-text URL' => [['base_url' => 123]],
        ];
    }

    /** @param  array<string, mixed>  $config */
    #[DataProvider('invalid')]
    public function test_unusable_settings_are_refused(array $config): void
    {
        $this->expectException(InvalidConfiguration::class);
        ClientOptions::fromConfig($config);
    }
}
