<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Links;

use Illuminate\Support\Facades\DB;
use Modules\DashboardStats\Context;
use Modules\DashboardStats\Metric;
use Modules\DashboardStats\MetricRegistry;

/**
 * dashboard-stats + identity link: customers. Copied in only when both modules are installed (at install or later,
 * whichever comes second); the module provider calls register() when this class exists.
 */
final class IdentityLink
{
    public static function register(MetricRegistry $registry): void
    {
        $registry->add(new Metric('identity.users_total', ['ar' => 'إجمالي العملاء', 'en' => 'Customers'], Metric::ADMIN, Metric::COUNT,
            fn (Context $c): int => DB::table('users')->where('user_type', 'client')->count()));

        $registry->add(new Metric('identity.users_new', ['ar' => 'عملاء جدد', 'en' => 'New customers'], Metric::ADMIN, Metric::COUNT,
            fn (Context $c): int => self::new($c)->count(),
            fn (Context $c): array => self::new($c)->get(['created_at'])->map(fn ($row): array => [(string) $row->created_at, 1])->all()));
    }

    private static function new(Context $c)
    {
        return DB::table('users')->where('user_type', 'client')
            ->where('created_at', '>=', $c->period->fromUtc()->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $c->period->toUtc()->format('Y-m-d H:i:s'));
    }
}
