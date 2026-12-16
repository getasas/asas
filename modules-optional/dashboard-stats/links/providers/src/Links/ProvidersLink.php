<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Links;

use Illuminate\Support\Facades\DB;
use Modules\DashboardStats\Context;
use Modules\DashboardStats\LedgerStats;
use Modules\DashboardStats\Metric;
use Modules\DashboardStats\MetricRegistry;
use Modules\Ledger\AccountType;
use Modules\Providers\Contracts\ProviderMoneySeam;
use Modules\Providers\Models\Provider;
use Modules\Providers\Services\ProviderMoney;

/**
 * dashboard-stats + providers link. Admin: how many providers are active, pending and new. Provider: its own money
 * (earned in the period, what it is owed now, what it owes now), read from the ledger through the module's own
 * services; providers depends on the ledger, so the ledger is always there.
 */
final class ProvidersLink
{
    public static function register(MetricRegistry $registry): void
    {
        foreach ([Provider::ACTIVE => ['مقدمو خدمة نشطون', 'Active providers'], Provider::PENDING => ['طلبات بانتظار الموافقة', 'Providers awaiting approval']] as $status => [$ar, $en]) {
            $registry->add(new Metric("providers.{$status}", ['ar' => $ar, 'en' => $en], Metric::ADMIN, Metric::COUNT,
                fn (Context $c): int => DB::table('providers')->where('status', $status)->count()));
        }

        $registry->add(new Metric('providers.new', ['ar' => 'مقدمو خدمة جدد', 'en' => 'New providers'], Metric::ADMIN, Metric::COUNT,
            fn (Context $c): int => self::created($c)->count(),
            fn (Context $c): array => self::created($c)->get(['created_at'])->map(fn ($row): array => [(string) $row->created_at, 1])->all()));

        $registry->add(new Metric('providers.earned', ['ar' => 'أرباح الفترة', 'en' => 'Earned in the period'], Metric::PROVIDER, Metric::MONEY,
            fn (Context $c): int => app(LedgerStats::class)->oneSide(AccountType::EARNINGS, self::owners($c), 'credit', $c->period, null),
            fn (Context $c): array => app(LedgerStats::class)->rows(AccountType::EARNINGS, self::owners($c), true, $c->period, null, 'credit')));

        $registry->add(new Metric('providers.earnings_balance', ['ar' => 'أرباح لم تُسوَّ بعد', 'en' => 'Earnings not yet settled'], Metric::PROVIDER, Metric::MONEY,
            fn (Context $c): int => app(ProviderMoney::class)->earnings(self::provider($c))->minor));

        $registry->add(new Metric('providers.owes_balance', ['ar' => 'مستحق للمنصة', 'en' => 'Owed to the platform'], Metric::PROVIDER, Metric::MONEY,
            fn (Context $c): int => app(ProviderMoney::class)->owes(self::provider($c))->minor));

        $registry->add(new Metric('providers.net_balance', ['ar' => 'الصافي بعد الديون', 'en' => 'Net after debts'], Metric::PROVIDER, Metric::MONEY,
            fn (Context $c): int => app(ProviderMoney::class)->earnings(self::provider($c))->subtract(app(ProviderMoney::class)->owes(self::provider($c)))->minor));
    }

    private static function created(Context $c)
    {
        return DB::table('providers')
            ->where('created_at', '>=', $c->period->fromUtc()->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $c->period->toUtc()->format('Y-m-d H:i:s'));
    }

    private static function provider(Context $c): Provider
    {
        return $c->provider instanceof Provider ? $c->provider : throw new \LogicException('A provider metric needs a provider.');
    }

    /** @return list<array{0: string, 1: int}> the ledger owners the providers module says hold this provider's money */
    private static function owners(Context $c): array
    {
        return array_map(fn ($owner): array => [$owner->getMorphClass(), (int) $owner->getKey()], app(ProviderMoneySeam::class)->ledgerOwners(self::provider($c)));
    }
}
