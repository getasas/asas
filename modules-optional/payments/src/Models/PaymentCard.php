<?php

declare(strict_types=1);

namespace Modules\Payments\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A card a customer saved for later charges (payments.saved-cards = on). Holds the gateway's token, encrypted, and
 * what the customer may see. Fully guarded: only PaymentService writes it. `token` and `extra` are hidden from JSON.
 */
class PaymentCard extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['token', 'token_hash', 'customer_ref', 'extra'];

    protected function casts(): array
    {
        return [
            'token'        => 'encrypted',
            'extra'        => 'encrypted:array',
            'exp_month'    => 'integer',
            'exp_year'     => 'integer',
            'consented_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** True when the card's expiry month has passed. A card with no expiry on file is never reported expired. */
    public function isExpired(): bool
    {
        if ($this->exp_month === null || $this->exp_year === null) {
            return false;
        }

        return now()->startOfMonth()->gt(now()->setDate($this->exp_year, $this->exp_month, 1)->startOfMonth());
    }
}
