<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw;

use Illuminate\Support\ServiceProvider;
use Optinet\SelcomPgw\Console\InstallSelcomCommand;
use Optinet\SelcomPgw\Console\ReconcileSelcomPaymentsCommand;
use Optinet\SelcomPgw\Selcom\SelcomTransport;
use Optinet\SelcomPgw\Services\PaymentProcessor;

/**
 * Registers Selcom PGW configuration, singletons, migrations, and webhook routes.
 * Auto-discovered by Laravel via `composer.json`.
 */
class SelcomServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/selcom.php', 'selcom');

        $this->app->singleton(SelcomTransport::class, function ($app): SelcomTransport {
            /** @var array<string, mixed> $config */
            $config = $app['config']->get('selcom', []);

            return new SelcomTransport(
                baseUrl: (string) ($config['base_url'] ?? ''),
                vendor: (string) ($config['vendor'] ?? ''),
                apiKey: (string) ($config['api_key'] ?? ''),
                apiSecret: (string) ($config['api_secret'] ?? ''),
                timezone: (string) ($config['timezone'] ?? 'Africa/Dar_es_Salaam'),
                timeout: (int) ($config['timeout'] ?? 30),
            );
        });

        $this->app->singleton(PaymentProcessor::class, function ($app): PaymentProcessor {
            return new PaymentProcessor($app->make(SelcomTransport::class));
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallSelcomCommand::class,
                ReconcileSelcomPaymentsCommand::class,
            ]);

            $this->publishes([
                __DIR__ . '/../config/selcom.php' => config_path('selcom.php'),
            ], 'selcom-config');

            $this->publishes([
                __DIR__ . '/../database/migrations' => database_path('migrations'),
            ], 'selcom-migrations');
        }

        if ((bool) config('selcom.load_migrations', true)) {
            $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        }

        if ((bool) config('selcom.webhook.enabled', true)) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/webhooks.php');
        }
    }
}
