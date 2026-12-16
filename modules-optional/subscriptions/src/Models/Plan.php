<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A plan a subscriber can buy: a price before VAT, a period, a trial and a feature map. Editing or archiving a plan
 * never changes a running subscription (it holds a snapshot). Written by the admin controller only.
 */
class Plan extends Model
{
    public const ACTIVE = 'active';

    public const ARCHIVED = 'archived';

    public const MONTHLY = 'monthly';

    public const YEARLY = 'yearly';

    public const DAYS = 'days';

    protected $table = 'subscription_plans';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'features'           => 'array',
            'commission_percent' => 'decimal:2',
            'price_minor'        => 'integer',
            'period_days'        => 'integer',
            'trial_days'         => 'integer',
            'sort_order'         => 'integer',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function price(): Money
    {
        return Money::ofMinor($this->price_minor, $this->currency);
    }
}
