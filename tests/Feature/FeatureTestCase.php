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

/**
 * Runs the package inside a Laravel application (Testbench). Every HTTP call
 * is faked (stray requests fail the test) and sleeping is faked, so no test
 * ever reaches Prembly or waits.
 */
abstract class FeatureTestCase extends TestCase
{
    protected const string KEY = 'test_sk_featuresuite0001';

    protected const string BVN = '22212345678';

    protected const string NIN = '12345678901';

    /** A minimal JPEG signature followed by filler. */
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

    /** A client on the faked HTTP factory, with the recording observer. */
    protected function client(?ClientOptions $options = null): PremblyClient
    {
        return new PremblyClient(
            Credentials::fromSecretKey(self::KEY),
            $options ?? new ClientOptions(appTag: 'appluxmax'),
            $this->http(),
            $this->observer,
        );
    }

    /** The application's HTTP factory, which Http::fake() fakes. */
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
