<?php

declare(strict_types=1);

namespace Modules\Bookings;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\RouteGroups;
use App\Support\Modules\UserRelations;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Modules\Bookings\Console\RemindCommand;
use Modules\Bookings\Console\SyncPaymentsCommand;
use Modules\Bookings\Contracts\BookingCommission;
use Modules\Bookings\Contracts\CheckoutCode;
use Modules\Bookings\Contracts\ServicePricing;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Exceptions\BookingException;
use Modules\Bookings\Exceptions\BookingsMisconfigured;
use Modules\Bookings\Listeners\HandlePaymentEvent;
use Modules\Bookings\Listeners\NotifyAboutBooking;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Services\BookingPayments;
use Modules\Bookings\Support\ConfigCommission;
use Modules\Bookings\Support\NoCheckoutCode;
use Modules\Bookings\Support\NoPricing;
use Modules\Payments\Events\PaymentAuthorized;
use Modules\Payments\Events\PaymentFailed;
use Modules\Payments\Events\PaymentPaid;

class BookingsServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'bookings';
    }

    protected function moduleCommands(): array
    {
        return [SyncPaymentsCommand::class, RemindCommand::class];
    }

    public function register(): void
    {
        parent::register();

        $this->app->bind(BookingCommission::class, ConfigCommission::class);
        $this->app->bind(ServicePricing::class, NoPricing::class);
        $this->app->bind(CheckoutCode::class, NoCheckoutCode::class);
    }

    public function boot(): void
    {
        $this->assertOptions();

        parent::boot();

        // Each module registers its own morph aliases (docs/MODULE-CONVENTIONS.md): payments stores `booking` as the payable.
        Relation::morphMap(['booking' => Booking::class]);

        // `bookings.manage` (services and schedule): owner has everything; managers get it here. Staff keep `work.*` only.
        $manager = (array) config('providers.abilities.manager', []);

        if (! in_array('bookings.manage', $manager, true)) {
            config(['providers.abilities.manager' => [...$manager, 'bookings.manage']]);
        }

        $this->loadProviderRoutes();
        Event::subscribe(NotifyAboutBooking::class);

        if (BookingPayments::available()) {
            foreach ([PaymentAuthorized::class, PaymentPaid::class, PaymentFailed::class] as $event) {
                Event::listen($event, HandlePaymentEvent::class);
            }
        }

        UserRelations::add('bookings', fn (User $user) => $user->hasMany(Booking::class, 'customer_id'));

        // Account deletion is refused while a booking is live or still ahead (cancelling means a gateway refund, which
        // must not run inside the deletion transaction). Finished bookings keep their rows with the notes cleared.
        AccountEraser::add('bookings', function (User $user): void {
            $open = Booking::query()->where('customer_id', $user->getKey())->whereIn('status', BookingStatus::liveValues())->where('ends_at', '>=', now()->subDay())->exists();

            if ($open) {
                throw BookingException::accountHasBookings();
            }

            Booking::query()->where('customer_id', $user->getKey())->update(['notes' => null]);
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            if (BookingPayments::available()) {
                $schedule->command('bookings:sync-payments')->everyMinute()->onOneServer()->withoutOverlapping();
            }

            $schedule->command('bookings:remind')->everyTenMinutes()->onOneServer()->withoutOverlapping();
        });
    }

    /** Refused at boot, with the reason, like payments does: an option that cannot work. */
    private function assertOptions(): void
    {
        $payment = (string) config('bookings.payment', 'at-venue');
        $accept  = (string) config('bookings.accept', 'manual');

        if (! in_array($payment, ['none', 'at-venue', 'online'], true)) {
            throw new BookingsMisconfigured("BOOKINGS_PAYMENT must be none, at-venue or online (got [{$payment}]).");
        }

        if (! in_array($accept, ['manual', 'auto'], true)) {
            throw new BookingsMisconfigured("BOOKINGS_ACCEPT must be manual or auto (got [{$accept}]).");
        }

        $late = (string) config('bookings.late_payment', 'restore');

        if (! in_array($late, ['restore', 'refund'], true)) {
            throw new BookingsMisconfigured("BOOKINGS_LATE_PAYMENT must be restore or refund (got [{$late}]).");
        }

        if ($payment === 'online' && ! BookingPayments::available()) {
            throw new BookingsMisconfigured('BOOKINGS_PAYMENT=online needs the payments module. Install it, or use at-venue or none.');
        }
    }

    /** /api/v1/provider/{provider}/...: the client group's auth, the role check is provider.can on each route. */
    private function loadProviderRoutes(): void
    {
        $auth = RouteGroups::middleware('client');

        // provider.can is the alias providers registers in its own boot; it is resolved when a request arrives.
        if ($auth === null || $this->app->routesAreCached()) {
            return;
        }

        Route::prefix('api/v1/provider/{provider}')
            ->middleware(array_merge(['api', 'set_locale', 'cors'], $auth))
            ->whereNumber('provider')
            ->group($this->modulePath().'/routes/provider.php');
    }
}
