<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void {}

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    protected function configureRateLimiting(): void
    {
        # Attached to the whole `api` group (bootstrap/app.php). Values: config/api.php.
        RateLimiter::for('api', function (Request $request) {
            if ($request->routeIs('webhooks.*')) {
                return Limit::none();
            }

            return Limit::perMinute(max(1, (int) config('api.rate_limit.per_minute', 120)))
                ->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        # Guest uploads, used only when config('media.public_upload') is on (routes/api/v1/guest/shell.php).
        RateLimiter::for('media-guest-upload', function (Request $request) {
            return Limit::perHour(max(1, (int) config('media.guest_upload_per_hour', 10)))->by($request->ip());
        });
    }
}
