<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Whilesmart\AgentActions\AgentActionsServiceProvider;
use Whilesmart\Automations\AutomationsServiceProvider;
use Whilesmart\OwnerAccess\OwnerAccessServiceProvider;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        Schema::create('test_owners', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });

        Schema::create('test_sources', function (Blueprint $table) {
            $table->id();
            $table->string('label')->nullable();
            $table->timestamps();
        });
    }

    protected function getPackageProviders($app): array
    {
        return [
            OwnerAccessServiceProvider::class,
            AgentActionsServiceProvider::class,
            AutomationsServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('automations.route_middleware', ['api']);
        $app['config']->set('automations.triggers', [
            'payment.succeeded' => ['Payment succeeded', 'A payment reached a completed state'],
        ]);
    }
}
