<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Models;

use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Subscriptions\Enums\SubscriptionStatus;

/**
 * A subscriber's subscription. The price, VAT rate, period, commission and features are a snapshot of the plan (renewed
 * at each renewal), so a plan edit never changes what is paid. Only SubscriptionFlow writes it (fully guarded).
 */
class Subscription extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status'               => SubscriptionStatus::class,
            'features'             => 'array',
            'commission_percent'   => 'decimal:2',
            'price_minor'          => 'integer',
            'period_number'        => 'integer',
            'cancel_at_period_end' => 'boolean',
            'trial_ends_at'        => 'datetime',
            'current_period_start' => 'datetime',
            'current_period_end'   => 'datetime',
            'cancelled_at'         => 'datetime',
            'past_due_at'          => 'datetime',
            'expired_at'           => 'datetime',
            'next_retry_at'        => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function nextPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'next_plan_id');
    }

    public function subscriber(): MorphTo
    {
        return $this->morphTo();
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_id');
    }

    public function periods(): HasMany
    {
        return $this->hasMany(SubscriptionPeriod::class);
    }

    public function price(): Money
    {
        return Money::ofMinor($this->price_minor, $this->currency);
    }

    /**
     * Does the subscriber have the plan's benefits now? Trialing and active, past due during the grace days, and a
     * cancelled one until the end of the period it paid for.
     */
    public function isEntitled(): bool
    {
        return match ($this->status) {
            SubscriptionStatus::Trialing, SubscriptionStatus::Active, SubscriptionStatus::PastDue => true,
            SubscriptionStatus::Cancelled                                                         => $this->current_period_end?->isFuture() ?? false,
            default                                                                               => false,
        };
    }
}
