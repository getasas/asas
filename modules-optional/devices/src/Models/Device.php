<?php

declare(strict_types=1);

namespace Modules\Devices\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Device extends Model
{
    protected $guarded = [];

    # ## Relations ###
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
