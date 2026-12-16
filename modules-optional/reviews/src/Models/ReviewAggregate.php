<?php

declare(strict_types=1);

namespace Modules\Reviews\Models;

use Illuminate\Database\Eloquent\Model;

/** The stored count, sum and average of the published reviews of one reviewed model, per criterion (id 0 = overall). Only Aggregator writes it. */
class ReviewAggregate extends Model
{
    public const OVERALL = 0;

    protected $guarded = ['*'];
}
