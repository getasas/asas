<?php

declare(strict_types=1);

namespace Modules\Providers\Console;

use App\Notifications\GeneralNotification;
use App\Support\Auth\PermissionHolders;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Modules\Providers\Models\Provider;
use Modules\Providers\Services\ProviderMoney;
use Modules\Providers\Support\ProviderNotifier;

/**
 * A provider's debt (a chargeback, a refund share the platform bore) is collected by hand. One that stays open for
 * providers.debt_alert_after_days notifies the staff who hold `admin.providers.debts` so they can collect it by hand,
 * and again every providers.debt_alert_repeat_days while it stays open; the provider's owners are told once when it
 * becomes overdue. Scheduled daily by the module.
 */
class AlertProviderDebtsCommand extends Command
{
    protected $signature = 'providers:alert-debts';

    protected $description = 'Notify admin about provider debts open longer than the limit';

    public function handle(ProviderMoney $money): int
    {
        $after  = (int) config('providers.debt_alert_after_days', 30);
        $repeat = (int) config('providers.debt_alert_repeat_days', 7);
        $alerts = 0;

        Provider::query()->orderBy('id')->chunkById(200, function ($providers) use ($money, $after, $repeat, &$alerts): void {
            foreach ($providers as $provider) {
                if ($provider->debt_alerted_at !== null && $provider->debt_alerted_at->gt(now()->subDays($repeat))) {
                    continue;
                }

                $since = $money->hasDebt($provider) ? $money->oldestOpenDebtAt($provider) : null;

                if ($since === null || $since->gt(now()->subDays($after))) {
                    continue;
                }

                $days = (int) $since->diffInDays(now());

                // The provider is told once per debt that became overdue (lead, 2026-12-13): the first alert since it opened.
                $told = ($provider->debt_alerted_at === null || $provider->debt_alerted_at->lt($since))
                    && ProviderNotifier::owners($provider, __('Your debt to the platform has been open for :days days. Please pay it.', ['days' => $days]), 'provider_debt_overdue', ['days_open' => $days]);

                if ($this->notifyAdmins($provider, $days) || $told) {
                    $provider->forceFill(['debt_alerted_at' => now()])->save();
                    $alerts++;
                }
            }
        });

        $this->info("Debt alerts sent for {$alerts} provider(s).");

        return self::SUCCESS;
    }

    /** True when somebody was notified (without holders or the notifications module the alert is tried again next run). */
    private function notifyAdmins(Provider $provider, int $days): bool
    {
        if (! class_exists(GeneralNotification::class)) {
            return false;
        }

        try {
            $holders = PermissionHolders::for('admin.providers.debts', (bool) config('providers.notify_super_admins'));
        } catch (InvalidArgumentException) {
            return false; // permissions:sync has not run
        }

        foreach ($holders as $holder) {
            $holder->notify(new GeneralNotification(__('A provider has owed the platform for :days days', ['days' => $days]), [
                'scenario' => 'provider_debt_overdue',
                'channels' => ['database'],
                'meta'     => ['notification_type' => 'provider', 'provider_id' => $provider->getKey(), 'days_open' => $days],
            ]));
        }

        return $holders->isNotEmpty();
    }
}
