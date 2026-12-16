<?php

declare(strict_types=1);

namespace Modules\Payments\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One destination's part of a split payment. Fixed at creation; only PaymentService writes it. */
class PaymentSplit extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount'              => 'integer',
            'refunded_amount'     => 'integer',
            'charged_back_amount' => 'integer',
        ];
    }

    public function money(): Money
    {
        return Money::ofMinor($this->amount, $this->currency);
    }

    /** What this destination may still give back, in minor units (not refunded, not in a chargeback). */
    public function refundableMinor(): int
    {
        return max(0, $this->amount - (int) $this->refunded_amount - (int) $this->charged_back_amount);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
