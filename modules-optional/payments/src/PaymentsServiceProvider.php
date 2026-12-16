<?php

declare(strict_types=1);

namespace Modules\Payments;

use App\Support\ProductionChecks;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;
use Modules\Ledger\AccountType;
use Modules\Payments\Console\ReconcilePaymentsCommand;
use Modules\Payments\Console\ResolveRefundsCommand;
use Modules\Payments\Console\ScrubWebhookSecretsCommand;
use Modules\Payments\Console\StubPayCommand;
use Modules\Payments\Enums\Feature;
use Modules\Payments\Exceptions\PaymentsMisconfigured;
use Modules\Payments\Models\PaymentDestination;
use Modules\Payments\Services\GatewayManager;
use Modules\Payments\Services\PaymentLedger;
use Modules\Payments\Services\PaymentService;

class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/payments.php', 'payments');
        $this->app->singleton(GatewayManager::class);
        $this->app->singleton(PaymentLedger::class);
        $this->app->singleton(PaymentService::class);
    }

    public function boot(): void
    {
        // This provider is not a ModuleServiceProvider, so it loads the module's lang/ar.json itself.
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');

        // An install option the driver cannot honour stops the app here, loudly, instead of being ignored at checkout.
        if ($errors = GatewayManager::configErrors()) {
            throw new PaymentsMisconfigured($errors);
        }

        // Each module registers its own morph aliases and ledger account types (docs/MODULE-CONVENTIONS.md).
        Relation::morphMap(['payment_destination' => PaymentDestination::class]);
        AccountType::register(PaymentLedger::SALES, AccountType::CREDIT, 'Platform revenue from its own sales (no split): the platform is the seller.');
        AccountType::register(PaymentLedger::CHARGEBACKS, AccountType::DEBIT, 'What the gateway took back from the platform for chargebacks, less what providers owe back.');

        ProductionChecks::addWarning('payments-capture', function (): array {
            if (config('payments.capture') !== 'manual') {
                return [];
            }

            $methods = array_map('trim', explode(',', (string) config('payments.methods')));

            return array_values(array_filter([
                in_array('mada', $methods, true) ? 'PAYMENTS_CAPTURE=manual with mada: some mada cards cannot be authorized only and an authorization expires; confirm with the gateway and capture within its window (payments:reconcile picks up expired ones).' : null,
                in_array('stcpay', $methods, true) ? 'PAYMENTS_CAPTURE=manual: stcpay has no authorize-only mode, so it is left out of the payment form.' : null,
            ]));
        });

        ProductionChecks::add('payments', function (): array {
            $driver = strtolower((string) config('payments.driver'));

            if ($driver === 'stub') {
                return ['PAYMENTS_DRIVER is `stub`: payments are faked and no money moves.'];
            }

            return GatewayManager::isTested($driver, Feature::Pay)
                ? []
                : ["PAYMENTS_DRIVER `{$driver}` is not marked tested: every checkout is refused until PAYMENTS_TESTED lists {$driver}:pay, set after a real sandbox run."];
        });

        ProductionChecks::add('payments-split', function (): array {
            $driver = strtolower((string) config('payments.driver'));

            return config('payments.split') !== 'on' || $driver === 'stub' || GatewayManager::isTested($driver, Feature::Split)
                ? []
                : ["PAYMENTS_SPLIT=on: every split payment is refused until PAYMENTS_TESTED lists {$driver}:split, set after a real sandbox charge with destinations."];
        });

        ProductionChecks::add('payments-saved-cards', function (): array {
            $driver = strtolower((string) config('payments.driver'));

            return config('payments.saved_cards') !== 'on' || $driver === 'stub' || GatewayManager::isTested($driver, Feature::ChargeSaved)
                ? []
                : ["PAYMENTS_SAVED_CARDS=on: every saved-card charge is refused until PAYMENTS_TESTED lists {$driver}:charge_saved, set after a real sandbox save and charge."];
        });

        ProductionChecks::addWarning('payments', function (): array {
            $driver = strtolower((string) config('payments.driver'));

            return $driver === 'stub' || GatewayManager::isTested($driver, Feature::Refund)
                ? []
                : ["Refunds through `{$driver}` are refused until PAYMENTS_TESTED lists {$driver}:refund (after a real sandbox refund)."];
        });

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');

        if ($this->app->runningInConsole()) {
            $this->commands(self::consoleCommands());
        }
    }

    /**
     * The module's artisan commands. `payments:stub-pay` fakes a paid payment, so it is listed only in the local and
     * testing environments: in staging and production the command does not exist (and refuses to run if it is called).
     *
     * @return list<class-string>
     */
    public static function consoleCommands(): array
    {
        return [
            ReconcilePaymentsCommand::class,
            ResolveRefundsCommand::class,
            ScrubWebhookSecretsCommand::class,
            ...(StubPayCommand::allowedHere() ? [StubPayCommand::class] : []),
        ];
    }
}
