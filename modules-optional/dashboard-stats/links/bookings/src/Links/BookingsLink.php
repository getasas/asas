<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Links;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Bookings\Enums\BookingStatus;
use Modules\DashboardStats\Context;
use Modules\DashboardStats\Metric;
use Modules\DashboardStats\MetricRegistry;

/**
 * dashboard-stats + bookings link: the same four numbers for the platform (admin) and for one provider.
 * Counts only, so the provider's staff may see them. No money: that is the ledger's.
 */
final class BookingsLink
{
    public static function register(MetricRegistry $registry): void
    {
        foreach ([Metric::ADMIN, Metric::PROVIDER] as $scope) {
            $registry->add(new Metric("bookings.{$scope}.created", ['ar' => 'حجوزات الفترة', 'en' => 'Bookings made in the period'], $scope, Metric::COUNT,
                fn (Context $c): int => self::made($c, $scope)->count(),
                fn (Context $c): array => self::made($c, $scope)->get(['created_at'])->map(fn ($row): array => [(string) $row->created_at, 1])->all()));

            $registry->add(new Metric("bookings.{$scope}.by_status", ['ar' => 'الحجوزات حسب الحالة', 'en' => 'Bookings by status'], $scope, Metric::BREAKDOWN,
                function (Context $c) use ($scope): array {
                    $counts = self::made($c, $scope)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

                    return collect(BookingStatus::cases())->mapWithKeys(fn (BookingStatus $s): array => [$s->value => (int) ($counts[$s->value] ?? 0)])->all();
                }));

            $registry->add(new Metric("bookings.{$scope}.today", ['ar' => 'مواعيد اليوم', 'en' => 'Appointments today'], $scope, Metric::COUNT,
                function (Context $c) use ($scope): int {
                    $today = $c->period->today($c->period->timezone);

                    return self::scoped($scope, $c)->whereNotIn('status', self::dead())
                        ->where('starts_at', '>=', $today->utc()->format('Y-m-d H:i:s'))
                        ->where('starts_at', '<', $today->addDay()->utc()->format('Y-m-d H:i:s'))->count();
                }));

            $registry->add(new Metric("bookings.{$scope}.upcoming", ['ar' => 'مواعيد قادمة', 'en' => 'Upcoming appointments'], $scope, Metric::COUNT,
                fn (Context $c): int => self::scoped($scope, $c)->whereIn('status', [BookingStatus::Requested->value, BookingStatus::Accepted->value])
                    ->where('starts_at', '>=', now()->utc()->format('Y-m-d H:i:s'))->count()));
        }
    }

    /** Bookings created in the period. */
    private static function made(Context $c, string $scope): Builder
    {
        return self::scoped($scope, $c)
            ->where('created_at', '>=', $c->period->fromUtc()->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $c->period->toUtc()->format('Y-m-d H:i:s'));
    }

    private static function scoped(string $scope, Context $c): Builder
    {
        $query = DB::table('bookings');

        return $scope === Metric::PROVIDER ? $query->where('provider_id', $c->provider?->getKey() ?? 0) : $query;
    }

    /** @return list<string> bookings that do not hold a slot or happen */
    private static function dead(): array
    {
        return [BookingStatus::AwaitingPayment->value, BookingStatus::Rejected->value, BookingStatus::Cancelled->value];
    }
}
