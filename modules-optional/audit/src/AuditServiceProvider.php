<?php

declare(strict_types=1);

namespace Modules\Audit;

use App\Contracts\Audit\AuditServiceInterface;
use App\Support\Modules\ModuleServiceProvider;
use Modules\Audit\Console\AuditRetentionCommand;
use Modules\Audit\Services\AuditService;

class AuditServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'audit';
    }

    protected function moduleCommands(): array
    {
        return [AuditRetentionCommand::class];
    }

    public function register(): void
    {
        parent::register();

        # The core binds a no-op implementation with bindIf(); this real one wins in either provider order.
        $this->app->bind(AuditServiceInterface::class, AuditService::class);
    }
}
