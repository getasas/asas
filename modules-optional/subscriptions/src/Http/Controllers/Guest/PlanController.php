<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Http\Controllers\Guest;

use Illuminate\Http\JsonResponse;
use Modules\Subscriptions\Models\Plan;
use Modules\Subscriptions\Support\Present;

/** The public list of plans a visitor can choose from: active ones, in the admin's order. */
class PlanController
{
    public function index(): JsonResponse
    {
        return json(Plan::query()->where('status', Plan::ACTIVE)->orderBy('sort_order')->orderBy('id')->get()->map(fn (Plan $p) => Present::plan($p))->all());
    }
}
