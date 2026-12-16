<?php

declare(strict_types=1);

namespace Modules\Ledger;

use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Ledger\Console\VerifyLedgerCommand;
use Modules\Ledger\Models\LedgerAccount;
use Modules\Ledger\Models\LedgerEntry;

class LedgerServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'ledger';
    }

    protected function moduleCommands(): array
    {
        return [VerifyLedgerCommand::class];
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(Ledger::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Each module registers its own morph aliases (docs/MODULE-CONVENTIONS.md).
        Relation::morphMap([
            'ledger_account' => LedgerAccount::class,
            'ledger_entry'   => LedgerEntry::class,
        ]);
    }
}
