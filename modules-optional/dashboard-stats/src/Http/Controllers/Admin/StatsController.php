<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Modules\DashboardStats\Context;
use Modules\DashboardStats\Http\Requests\PeriodRequest;
use Modules\DashboardStats\Metric;
use Modules\DashboardStats\StatsService;

/** Platform numbers. The route name is the permission (rbac.auto): `admin.stats.index` and, for money, `admin.stats.money`. */
class StatsController
{
    public function __construct(private readonly StatsService $stats) {}

    public function index(PeriodRequest $request): JsonResponse
    {
        return json($this->stats->collect(Metric::ADMIN, false, new Context($request->period()), $request->wantsSeries()));
    }

    public function money(PeriodRequest $request): JsonResponse
    {
        return json($this->stats->collect(Metric::ADMIN, true, new Context($request->period()), $request->wantsSeries()));
    }
}
