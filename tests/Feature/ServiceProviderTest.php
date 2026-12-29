<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use PremblyKyc\ClientOptions;
use PremblyKyc\Exception\InvalidConfiguration;
use PremblyKyc\Observer\NullRequestObserver;
use PremblyKyc\Observer\RequestObserver;
use PremblyKyc\PremblyClient;
use PremblyKyc\PremblyServiceProvider;
use PremblyKyc\Tests\Fixtures\PremblyResponses;

/** The client comes from the application's own configuration only. */
final class ServiceProviderTest extends FeatureTestCase
{
    public function test_the_package_config_is_merged_with_safe_defaults(): void
    {
        $this->assertSame('', config('prembly.api_key'), 'The package ships no key.');
        $this->assertSame('https://api.prembly.com', config('prembly.base_url'));
        $this->assertSame(30, config('prembly.timeout_seconds'));
        $this->assertSame(2, config('prembly.max_attempts'));
        $this->assertSame('bvn_basic', config('prembly.bvn_channel'));
        $this->assertSame('nin_level_2', config('prembly.nin_channel'));
        $this->assertNull(config('prembly.app_tag'));
    }

    public function test_the_application_boots_without_a_key_but_the_client_refuses_to_build(): void
    {
        $this->assertInstanceOf(NullRequestObserver::class, $this->app?->make(RequestObserver::class));

        $this->expectException(InvalidConfiguration::class);
        $this->app?->make(PremblyClient::class);
    }

    public function test_the_client_uses_the_applications_settings_and_observer(): void
    {
        config([
            'prembly.api_key' => 'live_sk_fromtheappenv01',
            'prembly.app_tag' => 'example-app',
            'prembly.max_attempts' => '1',
        ]);
        $this->bindObserver($this->observer);
        Http::fake(['*' => Http::response(PremblyResponses::bvnBasic())]);

        $client = $this->app?->make(PremblyClient::class);
        $this->assertInstanceOf(PremblyClient::class, $client);
        $client->verifyBvn($this->bvn());

        $this->assertTrue($client->isLive());
        $this->assertTrue($client->usesOfficialHost());
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-API-Key', 'live_sk_fromtheappenv01')
            && $request['metadata'] === ['app' => 'example-app']);
        $this->assertSame(['start#1', 'finish#1:success'], $this->observer->events);
    }

    public function test_the_config_file_can_be_published(): void
    {
        $paths = ServiceProvider::pathsToPublish(PremblyServiceProvider::class, 'prembly-config');

        $this->assertCount(1, $paths);
        $this->assertSame(config_path('prembly.php'), array_values($paths)[0]);
    }

    public function test_a_malformed_number_in_the_environment_is_refused_not_truncated(): void
    {
        putenv('PREMBLY_TIMEOUT_SECONDS=20s');
        try {
            $settings = require __DIR__.'/../../config/prembly.php';
        } finally {
            putenv('PREMBLY_TIMEOUT_SECONDS');
        }

        $this->assertSame('20s', $settings['timeout_seconds']);
        $this->expectException(InvalidConfiguration::class);
        ClientOptions::fromConfig($settings);
    }

    public function test_a_public_key_in_the_environment_is_refused(): void
    {
        config(['prembly.api_key' => 'live_pk_publishable']);

        $this->expectException(InvalidConfiguration::class);
        $this->app?->make(PremblyClient::class);
    }
}
