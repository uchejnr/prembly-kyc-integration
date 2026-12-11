<?php

declare(strict_types=1);

namespace PremblyKyc;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;
use PremblyKyc\Observer\NullRequestObserver;
use PremblyKyc\Observer\RequestObserver;

/**
 * Registers PremblyClient from the application's `prembly` configuration
 * (config/prembly.php, filled from the application's own .env). The client
 * is built when first needed, so an application that hasn't configured a
 * key still boots; resolving it without one throws InvalidConfiguration.
 * Applications bind their own RequestObserver to record attempts.
 */
final class PremblyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/prembly.php', 'prembly');

        $this->app->bindIf(RequestObserver::class, NullRequestObserver::class);

        $this->app->bind(PremblyClient::class, static function (Application $app): PremblyClient {
            $config = $app->make(Repository::class);
            $settings = $config->get('prembly');
            $settings = is_array($settings) ? $settings : [];
            $key = $settings['api_key'] ?? '';

            return new PremblyClient(
                Credentials::fromSecretKey(is_string($key) ? $key : ''),
                ClientOptions::fromConfig($settings),
                $app->make(Factory::class),
                $app->make(RequestObserver::class),
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/prembly.php' => $this->app->configPath('prembly.php')], 'prembly-config');
        }
    }
}
