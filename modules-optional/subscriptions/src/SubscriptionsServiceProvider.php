<?php

declare(strict_types=1);

namespace Modules\Subscriptions;

use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Modules\Payments\Events\PaymentFailed;
use Modules\Payments\Events\PaymentPaid;
use Modules\Subscriptions\Console\RemindCommand;
use Modules\Subscriptions\Console\RenewCommand;
use Modules\Subscriptions\Contracts\PeriodCode;
use Modules\Subscriptions\Exceptions\SubscriptionsMisconfigured;
use Modules\Subscriptions\Links\BookingsLink;
use Modules\Subscriptions\Listeners\HandlePaymentEvent;
use Modules\Subscriptions\Listeners\NotifyAboutSubscription;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Support\NoPeriodCode;
use Modules\Subscriptions\Support\Subscribers;

class SubscriptionsServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'subscriptions';
    }

    protected function moduleCommands(): array
    {
        return [RenewCommand::class, RemindCommand::class];
    }

    public function register(): void
    {
        parent::register();

        // A module that takes codes (coupons) replaces this in its boot().
        $this->app->bind(PeriodCode::class, NoPeriodCode::class);
    }

    public function boot(): void
    {
        $this->assertOptions();

        parent::boot();

        // Each module registers its own morph aliases (docs/MODULE-CONVENTIONS.md): payments stores `subscription` as the payable.
        Relation::morphMap(['subscription' => Subscription::class]);

        Event::subscribe(NotifyAboutSubscription::class);

        foreach ([PaymentPaid::class, PaymentFailed::class] as $event) {
            Event::listen($event, HandlePaymentEvent::class);
        }

        // subscriptions + bookings link: copied in only when both are installed (BookingCommission by the provider's plan).
        if (class_exists(BookingsLink::class)) {
            BookingsLink::register();
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('subscriptions:renew')->hourly()->onOneServer()->withoutOverlapping();
            $schedule->command('subscriptions:remind')->dailyAt('09:00')->onOneServer()->withoutOverlapping();
        });
    }

    /** Refused at boot, with the reason, like payments does: an option that cannot work. */
    private function assertOptions(): void
    {
        $subscribers = (string) config('subscriptions.subscribers', 'auto');
        $renewal     = (string) config('subscriptions.renewal', 'manual');
        $trial       = (string) config('subscriptions.trial', 'once');

        if (! in_array($subscribers, ['auto', 'users', 'providers', 'both'], true)) {
            throw new SubscriptionsMisconfigured("SUBSCRIPTIONS_SUBSCRIBERS must be auto, users, providers or both (got [{$subscribers}]).");
        }

        if (in_array($subscribers, ['providers', 'both'], true) && ! Subscribers::providersInstalled()) {
            throw new SubscriptionsMisconfigured("SUBSCRIPTIONS_SUBSCRIBERS={$subscribers} needs the providers module. Install it, or use users.");
        }

        if (! in_array($renewal, ['manual', 'auto'], true)) {
            throw new SubscriptionsMisconfigured("SUBSCRIPTIONS_RENEWAL must be manual or auto (got [{$renewal}]).");
        }

        if ($renewal === 'auto' && config('payments.saved_cards') !== 'on') {
            throw new SubscriptionsMisconfigured('SUBSCRIPTIONS_RENEWAL=auto needs saved cards: set PAYMENTS_SAVED_CARDS=on (a payments option with legal weight), or use manual renewal.');
        }

        if (! in_array($trial, ['once', 'per-plan', 'off'], true)) {
            throw new SubscriptionsMisconfigured("SUBSCRIPTIONS_TRIAL must be once, per-plan or off (got [{$trial}]).");
        }
    }
}
