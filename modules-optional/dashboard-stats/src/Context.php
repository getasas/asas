<?php

declare(strict_types=1);

namespace Modules\DashboardStats;

use Illuminate\Database\Eloquent\Model;

/** What a metric is asked about: the period, and for the provider scope the provider (a model, so no module is named here). */
final class Context
{
    public function __construct(public readonly Period $period, public readonly ?Model $provider = null) {}
}
