<?php

declare(strict_types=1);

namespace Modules\Commission;

use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\RouteGroups;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Modules\Commission\Console\CloseCommissionPeriodCommand;
use Modules\Commission\Console\ReconcileSettlementsCommand;
use Modules\Commission\Console\SubmitPendingDocumentsCommand;
use Modules\Commission\Contracts\InvoiceAuthority;
use Modules\Commission\Events\CommissionDocumentIssued;
use Modules\Commission\Listeners\SubmitToAuthority;
use Modules\Commission\Support\NullInvoiceAuthority;

class CommissionServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'commission';
    }

    protected function moduleCommands(): array
    {
        return [CloseCommissionPeriodCommand::class, SubmitPendingDocumentsCommand::class, ReconcileSettlementsCommand::class];
    }

    public function register(): void
    {
        parent::register();

        // The ZATCA seam: a later module rebinds this interface; the default does nothing.
        $this->app->singleton(InvoiceAuthority::class, NullInvoiceAuthority::class);
    }

    public function boot(): void
    {
        parent::boot();

        $this->loadViewsFrom($this->modulePath().'/resources/views', 'commission');
        $this->loadProviderRoutes();

        Event::listen(CommissionDocumentIssued::class, SubmitToAuthority::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('commission:close-period')->dailyAt('02:30')->onOneServer()->withoutOverlapping();
            $schedule->command('commission:submit-pending')->hourly()->onOneServer()->withoutOverlapping();
            $schedule->command('commission:reconcile')->dailyAt('03:30')->onOneServer()->withoutOverlapping();
        });
    }

    /** /api/v1/provider/{provider}/commission/...: the client group's auth, the role check is provider.can on each route. */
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
