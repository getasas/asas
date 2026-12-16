<?php

namespace Modules\Verification;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Verification\Events\VerificationCompleted;
use Modules\Verification\Listeners\VerificationCompletedListener;
use Modules\Verification\Services\VerificationService;

class VerificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/verification.php', 'verification');
        $this->app->singleton('verification_facade', function ($app) {
            return $app->make(VerificationService::class);
        });
    }

    public function boot(): void
    {
        if (config('verification.load_routes', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->mergeConfigFrom(__DIR__.'/../config/verification.php', 'verification');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'verification');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'verification');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');

        $this->publishes([
            __DIR__.'/../config/verification.php' => config_path('verification.php'),
        ], 'verification-config');

        Event::listen(
            VerificationCompleted::class,
            [VerificationCompletedListener::class, 'handle']
        );
    }
}
