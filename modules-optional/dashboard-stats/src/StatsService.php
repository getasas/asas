<?php

declare(strict_types=1);

namespace Modules\DashboardStats;

use App\Support\Money;
use App\Support\ProjectCurrency;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Runs the registered metrics for one scope. A metric that throws is reported and left out: one broken source never
 * takes the whole dashboard down. Non-money metrics are cached for `dashboard-stats.cache_ttl` seconds under a key
 * that holds the scope, the provider, the period and the series flag; money metrics are never cached.
 */
final class StatsService
{
    public function __construct(private readonly MetricRegistry $registry) {}

    /** @return array{currency?: string, from: string, to: string, group: string, timezone: string, metrics: list<array<string, mixed>>} */
    public function collect(string $scope, bool $money, Context $context, bool $series): array
    {
        $period  = $context->period;
        $metrics = [];

        foreach ($this->registry->for($scope, $money) as $metric) {
            try {
                $metrics[] = $metric->isMoney() ? $this->run($metric, $context, $series) : $this->cached($metric, $context, $series);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return [
            'currency' => ProjectCurrency::code(),
            'from'     => $period->from->format('Y-m-d'),
            'to'       => $period->to->format('Y-m-d'),
            'group'    => $period->group,
            'timezone' => $period->timezone,
            'metrics'  => $metrics,
        ];
    }

    /** @return array<string, mixed> */
    private function cached(Metric $metric, Context $context, bool $series): array
    {
        $ttl = (int) config('dashboard-stats.cache_ttl', 0);

        if ($ttl <= 0) {
            return $this->run($metric, $context, $series);
        }

        $period = $context->period;
        $key    = implode(':', ['dashboard-stats', $metric->scope, $context->provider?->getKey() ?? '-', $metric->key, $period->from->format('Ymd'), $period->to->format('Ymd'), $period->group, $period->timezone, $series ? 's' : 'v']);

        return Cache::remember($key, $ttl, fn (): array => $this->run($metric, $context, $series));
    }

    /** @return array<string, mixed> */
    private function run(Metric $metric, Context $context, bool $series): array
    {
        $currency = ProjectCurrency::code();
        $value    = ($metric->value)($context);
        $out      = ['key' => $metric->key, 'label' => $metric->label, 'type' => $metric->type];

        if ($metric->type === Metric::MONEY) {
            $out['value'] = $this->money((int) $value, $currency);
        } else {
            $out['value'] = $value;
        }

        if ($series && $metric->rows !== null) {
            $points        = $context->period->series(($metric->rows)($context));
            $out['series'] = $metric->type === Metric::MONEY
                ? array_map(fn (array $point): array => ['at' => $point['at'], 'value' => $this->money($point['value'], $currency)], $points)
                : $points;
        }

        return $out;
    }

    /** @return array{minor: int, amount: string} */
    private function money(int $minor, string $currency): array
    {
        return ['minor' => $minor, 'amount' => Money::ofMinor($minor, $currency)->toMajorString()];
    }
}
