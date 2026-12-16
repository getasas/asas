<?php

declare(strict_types=1);

namespace Modules\Payments\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A chargeback the platform lost at the gateway, recorded by an admin (status `lost`), and set `won` when the dispute
 * is later decided for the platform. Fully guarded: only Chargebacks writes it.
 */
class PaymentChargeback extends Model
{
    public const LOST = 'lost';

    public const WON = 'won';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'fee'    => 'integer',
            'splits' => 'array',
            'won_at' => 'datetime',
        ];
    }

    public function money(): Money
    {
        return Money::ofMinor($this->amount, $this->currency);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
