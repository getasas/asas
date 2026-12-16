<?php

declare(strict_types=1);

namespace Modules\Providers;

use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\RouteGroups;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Modules\Approvals\Events\ApprovalDecided;
use Modules\Ledger\AccountType;
use Modules\Ledger\Events\EntryPosted;
use Modules\Providers\Console\AlertProviderDebtsCommand;
use Modules\Providers\Contracts\DebtRecovery;
use Modules\Providers\Contracts\ProviderMoneySeam;
use Modules\Providers\Http\Middleware\ProviderCan;
use Modules\Providers\Listeners\AnnounceProviderApproval;
use Modules\Providers\Listeners\NotifyProviderApplicant;
use Modules\Providers\Listeners\NotifyProviderOfDebt;
use Modules\Providers\Models\Provider;
use Modules\Providers\Services\ProviderDebts;
use Modules\Providers\Support\LocalMoneySeam;
use Modules\Providers\Support\NoDebtRecovery;
use Modules\Providers\Support\PaymentsMoneySeam;

class ProvidersServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'providers';
    }

    protected function moduleCommands(): array
    {
        return [AlertProviderDebtsCommand::class];
    }

    public function register(): void
    {
        parent::register();

        // With payments installed, the provider's PaymentDestination rows are the ledger owners of its earnings and
        // debts; without it the provider itself is. See Contracts/ProviderMoneySeam.
        $this->app->singleton(ProviderMoneySeam::class, PaymentsMoneySeam::available() ? PaymentsMoneySeam::class : LocalMoneySeam::class);

        // A smaller split to recover a debt is not built (lead, 2026-12-13): a project binds its own DebtRecovery.
        $this->app->bindIf(DebtRecovery::class, NoDebtRecovery::class);

        AccountType::register(ProviderDebts::COLLECTED, AccountType::DEBIT, 'Provider debts paid to the platform by transfer (match them against the bank statement).');
        AccountType::register(ProviderDebts::WRITTEN_OFF, AccountType::DEBIT, 'Provider debts the platform gave up, with a reason (an expense; its VAT treatment is for the accountant).');
    }

    public function boot(): void
    {
        parent::boot();

        // Each module registers its own morph aliases (docs/MODULE-CONVENTIONS.md): ledger owners and approvals use it.
        Relation::morphMap(['provider' => Provider::class]);

        $this->app->make(Router::class)->aliasMiddleware('provider.can', ProviderCan::class);
        $this->loadProviderRoutes();

        Event::listen(ApprovalDecided::class, AnnounceProviderApproval::class);
        Event::listen(ApprovalDecided::class, NotifyProviderApplicant::class);
        Event::listen(EntryPosted::class, NotifyProviderOfDebt::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('providers:alert-debts')->daily()->onOneServer()->withoutOverlapping();
        });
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
