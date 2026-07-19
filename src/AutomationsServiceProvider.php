<?php

namespace Whilesmart\Automations;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Whilesmart\AgentActions\Events\AgentActionExecuted;
use Whilesmart\AgentActions\Events\AgentActionFailed;
use Whilesmart\Automations\Console\ProcessWaitingRunsCommand;
use Whilesmart\Automations\Listeners\ResumeRunOnActionSettled;
use Whilesmart\Automations\Support\TriggerRegistry;

class AutomationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/automations.php', 'automations');

        $this->app->singleton(TriggerRegistry::class, function () {
            $registry = new TriggerRegistry;

            foreach ((array) config('automations.triggers', []) as $key => $definition) {
                [$label, $description] = $this->normalizeTrigger($key, $definition);
                $registry->register($key, $label, $description);
            }

            return $registry;
        });

        $this->app->singleton(FlowRunner::class);
        $this->app->singleton(AutomationDispatcher::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->publishes([
            __DIR__.'/../config/automations.php' => config_path('automations.php'),
        ], 'automations-config');

        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'automations-migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([
                ProcessWaitingRunsCommand::class,
            ]);
        }

        Event::listen(AgentActionExecuted::class, [ResumeRunOnActionSettled::class, 'handle']);
        Event::listen(AgentActionFailed::class, [ResumeRunOnActionSettled::class, 'handle']);

        if (config('automations.register_routes', true)) {
            Route::middleware(config('automations.route_middleware', ['api', 'auth:sanctum']))
                ->prefix(config('automations.route_prefix', 'api'))
                ->group(__DIR__.'/../routes/api.php');
        }
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function normalizeTrigger(string $key, mixed $definition): array
    {
        if (is_array($definition)) {
            return [(string) ($definition[0] ?? $key), $definition[1] ?? null];
        }

        return [(string) $definition, null];
    }
}
