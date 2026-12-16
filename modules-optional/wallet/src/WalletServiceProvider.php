<?php

declare(strict_types=1);

namespace Modules\Wallet;

use App\Models\User;
use App\Support\Modules\UserRelations;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;
use Modules\Ledger\AccountType;
use Modules\Wallet\Console\VerifyWalletLedgerCommand;
use Modules\Wallet\Models\Wallet;
use Modules\Wallet\Services\WalletService;

class WalletServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/wallet.php', 'wallet');
        $this->app->singleton(WalletService::class);

        AccountType::register(Wallet::ACCOUNT_TYPE, AccountType::CREDIT, 'In-app credit the platform owes its owner. Non-cash: spent in the app, never withdrawn.');
        AccountType::register(Wallet::COUNTER_TYPE, AccountType::DEBIT, 'Platform side of wallet credit: equals all customer_credit outstanding.');
    }

    public function boot(): void
    {
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');

        Relation::morphMap(['wallet' => Wallet::class]);

        // Adds $user->wallet without editing the core User model; the registry lets core code ask whether it exists.
        UserRelations::add('wallet', fn (User $user): MorphOne => $user->morphOne(Wallet::class, 'owner'));

        if ($this->app->runningInConsole()) {
            $this->commands([VerifyWalletLedgerCommand::class]);
        }
    }
}
