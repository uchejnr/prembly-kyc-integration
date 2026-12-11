<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Feature;

use Illuminate\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Orchestra\Testbench\TestCase;
use PremblyKyc\ClientOptions;
use PremblyKyc\Credentials;
use PremblyKyc\Input\IdentityNumber;
use PremblyKyc\Observer\RequestObserver;
use PremblyKyc\PremblyClient;
use PremblyKyc\PremblyServiceProvider;
use PremblyKyc\Tests\Support\RecordingObserver;

/** No test reaches Prembly or sleeps: HTTP and Sleep are faked. */
abstract class FeatureTestCase extends TestCase
{
    protected const string KEY = 'test_sk_featuresuite0001';

    protected const string BVN = '22212345678';

    protected const string NIN = '12345678901';

    protected const string JPEG = "\xFF\xD8\xFF\xE0".'0000JFIF-test-image-bytes';

    protected RecordingObserver $observer;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Sleep::fake();
        $this->observer = new RecordingObserver;
    }

    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [PremblyServiceProvider::class];
    }

    protected function client(?ClientOptions $options = null): PremblyClient
    {
        return new PremblyClient(
            Credentials::fromSecretKey(self::KEY),
            $options ?? new ClientOptions(appTag: 'example-app'),
            $this->http(),
            $this->observer,
        );
    }

    protected function http(): Factory
    {
        $factory = $this->app?->make(Factory::class);
        $this->assertInstanceOf(Factory::class, $factory);

        return $factory;
    }

    protected function bvn(): IdentityNumber
    {
        return IdentityNumber::bvn(self::BVN);
    }

    protected function nin(): IdentityNumber
    {
        return IdentityNumber::nin(self::NIN);
    }

    protected function bindObserver(RequestObserver $observer): void
    {
        $this->app?->instance(RequestObserver::class, $observer);
    }
}
