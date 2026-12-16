<?php

declare(strict_types=1);

namespace Modules\DashboardStats;

use InvalidArgumentException;

/** The metrics the installed modules contributed (through the links of this module), by scope. */
final class MetricRegistry
{
    /** @var array<string, Metric> */
    private array $metrics = [];

    public function add(Metric $metric): void
    {
        if (isset($this->metrics[$metric->key])) {
            throw new InvalidArgumentException("Metric [{$metric->key}] is registered twice.");
        }

        $this->metrics[$metric->key] = $metric;
    }

    /** @return list<Metric> */
    public function for(string $scope, bool $money): array
    {
        return array_values(array_filter($this->metrics, fn (Metric $metric): bool => $metric->scope === $scope && $metric->isMoney() === $money));
    }

    public function has(string $scope, bool $money): bool
    {
        return $this->for($scope, $money) !== [];
    }
}
