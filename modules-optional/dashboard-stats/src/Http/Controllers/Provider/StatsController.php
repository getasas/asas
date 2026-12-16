<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Http\Controllers\Provider;

use Illuminate\Http\JsonResponse;
use Modules\DashboardStats\Context;
use Modules\DashboardStats\Http\Requests\PeriodRequest;
use Modules\DashboardStats\Metric;
use Modules\DashboardStats\StatsService;
use Modules\Providers\Models\Provider;

/** One provider's own numbers. `provider.can` has already proved the user is a member of this provider. */
class StatsController
{
    public function __construct(private readonly StatsService $stats) {}

    public function index(PeriodRequest $request, Provider $provider): JsonResponse
    {
        return json($this->stats->collect(Metric::PROVIDER, false, new Context($request->period(), $provider), $request->wantsSeries()));
    }

    public function money(PeriodRequest $request, Provider $provider): JsonResponse
    {
        return json($this->stats->collect(Metric::PROVIDER, true, new Context($request->period(), $provider), $request->wantsSeries()));
    }
}
