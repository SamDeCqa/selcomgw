<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Optinet\SelcomPgw\Facades\Selcom;
use Optinet\SelcomPgw\SelcomServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        Schema::create('fake_orders', function (Blueprint $table): void {
            $table->id();
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('TZS');
            $table->string('status')->default('pending');
            $table->string('failure_reason')->nullable();
            $table->timestamps();
        });
    }

    protected function getPackageProviders($app): array
    {
        return [
            SelcomServiceProvider::class,
        ];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'Selcom' => Selcom::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $app['config']->set('selcom.base_url', 'https://apigwtest.selcommobile.com/v1');
        $app['config']->set('selcom.vendor', 'TILL123456');
        $app['config']->set('selcom.api_key', 'test-api-key');
        $app['config']->set('selcom.api_secret', 'test-api-secret');
        $app['config']->set('selcom.timezone', 'Africa/Dar_es_Salaam');
        $app['config']->set('selcom.timeout', 10);
    }
}
