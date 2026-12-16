<?php

declare(strict_types=1);

namespace Modules\Offers;

use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\RouteGroups;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Modules\Approvals\Events\ApprovalDecided;
use Modules\Bookings\Contracts\ServicePricing;
use Modules\Bookings\Events\BookingCancelled;
use Modules\Bookings\Events\BookingRejected;
use Modules\Bookings\Events\BookingRestored;
use Modules\Offers\Exceptions\OffersMisconfigured;
use Modules\Offers\Listeners\MarkRejected;
use Modules\Offers\Listeners\ReleaseRedemption;
use Modules\Offers\Listeners\RetakeRedemption;
use Modules\Offers\Models\Offer;
use Modules\Offers\Services\OfferPricing;

class OffersServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'offers';
    }

    public function boot(): void
    {
        $this->assertOptions();

        parent::boot();

        // Bound in boot(), after every module registered: bookings binds NoPricing in its own register() and this binding replaces it.
        $this->app->bind(ServicePricing::class, OfferPricing::class);

        // Each module registers its own morph aliases (docs/MODULE-CONVENTIONS.md): approvals stores `offer` as the approvable.
        Relation::morphMap(['offer' => Offer::class]);

        Event::listen([BookingCancelled::class, BookingRejected::class], ReleaseRedemption::class);
        Event::listen(BookingRestored::class, RetakeRedemption::class);
        Event::listen(ApprovalDecided::class, MarkRejected::class);

        // `offers.manage`: owner has everything; managers get it here. Staff keep `work.*` only.
        $manager = (array) config('providers.abilities.manager', []);

        if (! in_array('offers.manage', $manager, true)) {
            config(['providers.abilities.manager' => [...$manager, 'offers.manage']]);
        }

        $this->loadProviderRoutes();
    }

    /** Refused at boot, with the reason, like bookings and reviews do: an option value that cannot work. */
    private function assertOptions(): void
    {
        $rules = ['approval' => ['required', 'off'], 'max_discount_percent' => ['50', '70', '90']];

        foreach ($rules as $key => $allowed) {
            $value = (string) config("offers.{$key}");

            if (! in_array($value, $allowed, true)) {
                throw new OffersMisconfigured('OFFERS_'.strtoupper($key).' must be one of '.implode(', ', $allowed)." (got [{$value}]).");
            }
        }
    }

    /** /api/v1/provider/{provider}/...: the client group's auth, the role check is provider.can on each route. */
    private function loadProviderRoutes(): void
    {
        $auth = RouteGroups::middleware('client');

        if ($auth === null || $this->app->routesAreCached()) {
            return;
        }

        Route::prefix('api/v1/provider/{provider}')
            ->middleware(array_merge(['api', 'set_locale', 'cors'], $auth))
            ->whereNumber('provider')
            ->group($this->modulePath().'/routes/provider.php');
    }
}
