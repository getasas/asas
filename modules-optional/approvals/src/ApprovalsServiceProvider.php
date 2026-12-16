<?php

declare(strict_types=1);

namespace Modules\Approvals;

use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Modules\Approvals\Events\ApprovalSubmitted;
use Modules\Approvals\Listeners\NotifyApprovalHolders;
use Modules\Approvals\Models\ApprovalRequest;

class ApprovalsServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'approvals';
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(Approvals::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Each module registers its own morph aliases (docs/MODULE-CONVENTIONS.md).
        Relation::morphMap(['approval_request' => ApprovalRequest::class]);

        // Admin inbox: tell the staff who hold `admin.approvals.index` (a no-op without identity or notifications).
        Event::listen(ApprovalSubmitted::class, NotifyApprovalHolders::class);
    }
}
