<?php

declare(strict_types=1);

namespace Modules\Exports;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\RouteGroups;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Modules\Exports\Console\PruneExportsCommand;
use Modules\Exports\Exceptions\ExportsMisconfigured;
use Modules\Exports\Http\Controllers\DownloadController;
use Modules\Exports\Links\BookingsExport;
use Modules\Exports\Links\UsersExport;
use Modules\Exports\Listeners\NotifyExportFinished;
use Modules\Exports\Models\Export;
use Modules\Exports\Services\ExportService;
use Modules\Exports\Support\ExportLists;

class ExportsServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'exports';
    }

    protected function moduleCommands(): array
    {
        return [PruneExportsCommand::class];
    }

    public function boot(): void
    {
        $this->assertOptions();

        parent::boot();

        // Each module registers its own morph aliases (docs/MODULE-CONVENTIONS.md).
        Relation::morphMap(['export' => Export::class]);

        AccountEraser::add('exports', fn (User $user) => $this->app->make(ExportService::class)->eraseFor($user));

        // The links ship their classes into this module; each is picked up when it is there.
        foreach ([UsersExport::class, BookingsExport::class] as $list) {
            if (class_exists($list)) {
                ExportLists::register(new $list);
            }
        }

        if (class_exists(NotifyExportFinished::class)) {
            Event::subscribe(NotifyExportFinished::class);
        }

        $this->loadDownloadRoute();

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('exports:prune')->hourly()->onOneServer()->withoutOverlapping();
        });
    }

    /** Refused at boot, with the reason, like the other modules: an option that cannot work. */
    private function assertOptions(): void
    {
        $days = (string) config('exports.keep_days', '7');

        if (! in_array($days, ['1', '7', '30'], true)) {
            throw new ExportsMisconfigured("EXPORTS_KEEP_DAYS must be 1, 7 or 30 (got [{$days}]).");
        }
    }

    /**
     * GET /api/v1/exports/{export}/download: no login and no permission middleware (the signature is the pass), and
     * only where there are admins to make exports.
     */
    private function loadDownloadRoute(): void
    {
        if (RouteGroups::middleware('admin') === null || $this->app->routesAreCached()) {
            return;
        }

        Route::prefix('api/v1')
            ->middleware(['api', 'set_locale', 'cors', 'signed:relative'])
            ->group(function (): void {
                Route::get('exports/{export}/download', DownloadController::class)->whereNumber('export')->name('exports.download');
            });
    }
}
