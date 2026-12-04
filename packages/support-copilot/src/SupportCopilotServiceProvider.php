<?php

namespace Krivbass3d\SupportCopilot;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class SupportCopilotServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/support-copilot.php', 'support-copilot');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if (config('support-copilot.routes.enabled')) {
            Route::middleware(config('support-copilot.routes.middleware'))
                ->prefix(config('support-copilot.routes.prefix'))
                ->as('support-copilot.')
                ->group(__DIR__.'/../routes/web.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\DoctorCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/support-copilot.php' => config_path('support-copilot.php'),
            ], 'support-copilot-config');
        }
    }
}
