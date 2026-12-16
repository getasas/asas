<?php

declare(strict_types=1);

namespace Modules\Payments\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Payments\Enums\RefundStatus;

/** Fully guarded: only PaymentService writes refunds. */
class PaymentRefund extends Model
{
    public const SOURCE_APP = 'app';

    public const SOURCE_GATEWAY = 'gateway';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount'               => 'integer',
            'gateway_fee_returned' => 'integer',
            'splits'               => 'array',
            'status'               => RefundStatus::class,
            'settled_at'           => 'datetime',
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
