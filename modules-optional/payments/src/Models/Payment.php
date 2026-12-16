<?php

declare(strict_types=1);

namespace Modules\Payments\Models;

use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Payments\Enums\PaymentStatus;

/** Fully guarded: only PaymentService writes status, paid_at and the gateway fields (forceCreate/forceFill). */
class Payment extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount'              => 'integer',
            'refunded_amount'     => 'integer',
            'charged_back_amount' => 'integer',
            'gateway_fee'         => 'integer',
            'status'              => PaymentStatus::class,
            'paid_at'             => 'datetime',
            'meta'                => 'array',
        ];
    }

    public function money(): Money
    {
        return Money::ofMinor($this->amount, $this->currency);
    }

    /**
     * The create call got no answer (timeout, 5xx): the gateway may hold a charge we have no id for. Such a payment stays
     * `pending` (the status is NOT new, so other modules keep treating it as "not settled, do not give up on it") until
     * the gateway's API, a webhook or a person settles it. Never expire it, never start it again under a new reference.
     */
    public function isInDoubt(): bool
    {
        return $this->status === PaymentStatus::Pending && $this->gateway_reference === null && ($this->meta['create_in_doubt'] ?? false) === true;
    }

    /** What may still be refunded, in minor units: not refunded and not taken back by a chargeback (pending refunds are not subtracted here). */
    public function refundableMinor(): int
    {
        return max(0, $this->amount - (int) $this->refunded_amount - (int) $this->charged_back_amount);
    }

    public function chargebacks(): HasMany
    {
        return $this->hasMany(PaymentChargeback::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class);
    }

    /** Who gets which part (payments.split = on). Empty: the whole payment is the platform's. */
    public function splits(): HasMany
    {
        return $this->hasMany(PaymentSplit::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }
}
