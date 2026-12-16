<?php

declare(strict_types=1);

namespace Modules\Commission\Models;

use Illuminate\Database\Eloquent\Model;

/** The last number issued in a series. Locked by the issuing transaction; written only by CommissionCloser. */
class CommissionSequence extends Model
{
    protected $guarded = ['*'];
}
