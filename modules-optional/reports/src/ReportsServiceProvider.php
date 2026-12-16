<?php

declare(strict_types=1);

namespace Modules\Reports;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\UserRelations;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Reports\Models\Report;
use Modules\Reports\Models\UserBlock;
use Modules\Reports\Services\BlockService;
use Modules\Reports\Services\ReportService;
use Modules\Reports\Support\ReportTargets;
use Modules\Reports\Targets\UserReportTarget;

class ReportsServiceProvider extends ModuleServiceProvider
{
    /** Classes the links of other modules ship into this module; each one registers its own target or hook when it is there. */
    private const LINKS = [
        'Modules\\Reports\\Links\\ChatMessageReportTarget',
        'Modules\\Reports\\Links\\ChatBlockHooks',
        'Modules\\Reports\\Links\\ReviewReportTarget',
    ];

    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'reports';
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(ReportService::class);
        $this->app->singleton(BlockService::class);
    }

    public function boot(): void
    {
        $this->assertOptions();

        parent::boot();

        // Each module registers its own morph aliases (docs/MODULE-CONVENTIONS.md). The user's alias is identity's, which this module depends on.
        Relation::morphMap(['content_report' => Report::class]);

        UserRelations::add('reports_made', fn (User $user) => $user->hasMany(Report::class, 'reporter_id'));
        UserRelations::add('blocks', fn (User $user) => $user->hasMany(UserBlock::class, 'blocker_id'));

        // Account deletion: blocks go, what the person reported keeps its reason and loses the note, evidence about them is cleared.
        AccountEraser::add('reports', function (User $user): void {
            $this->app->make(ReportService::class)->eraseUser($user);
            $this->app->make(BlockService::class)->eraseUser($user);
        });

        // The user is the one target this module can register by itself (the model is identity's).
        ReportTargets::register(new UserReportTarget);

        foreach (self::LINKS as $link) {
            if (class_exists($link)) {
                $link::register();
            }
        }
    }

    /** Refused at boot, with the reason, like the other modules do: an option value that cannot work. */
    private function assertOptions(): void
    {
        $after = (string) config('reports.auto_hide_after', 'off');

        if (! in_array($after, ['off', '3', '5', '10'], true)) {
            throw new \RuntimeException("REPORTS_AUTO_HIDE_AFTER must be off, 3, 5 or 10 (got [{$after}]).");
        }

        if (! in_array((int) config('reports.limit_per_day', 20), [10, 20, 50], true)) {
            throw new \RuntimeException('REPORTS_LIMIT_PER_DAY must be 10, 20 or 50.');
        }
    }
}
