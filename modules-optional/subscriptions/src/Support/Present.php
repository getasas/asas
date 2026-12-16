<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Support;

use App\Support\Money;
use Modules\Subscriptions\Models\Plan;
use Modules\Subscriptions\Models\Subscription;

/** How the API shows a plan and a subscription: money as {minor, amount, vat}, times in ISO 8601. */
final class Present
{
    /** @return array{minor: int, amount: string} */
    public static function money(int $minor, string $currency): array
    {
        return ['minor' => $minor, 'amount' => Money::ofMinor($minor, $currency)->toMajorString()];
    }

    /** @return array<string, mixed> */
    public static function plan(Plan $plan, bool $admin = false): array
    {
        return [
            'id'             => $plan->getKey(),
            'name_ar'        => $plan->name_ar,
            'name_en'        => $plan->name_en,
            'description_ar' => $plan->description_ar,
            'description_en' => $plan->description_en,
            'price'          => self::money($plan->price_minor, $plan->currency),
            'currency'       => $plan->currency,
            'period'         => $plan->period,
            'period_days'    => $plan->period_days,
            'trial_days'     => $plan->trial_days,
            'features'       => $plan->features ?? (object) [],
            'sort_order'     => $plan->sort_order,
        ] + ($admin ? ['status' => $plan->status, 'commission_percent' => $plan->commission_percent, 'subscriptions' => $plan->subscriptions()->count()] : []);
    }

    /** @return array<string, mixed> */
    public static function subscription(Subscription $s, bool $admin = false): array
    {
        return [
            'id'                   => $s->getKey(),
            'status'               => $s->status->value,
            'entitled'             => $s->isEntitled(),
            'plan_id'              => $s->plan_id,
            'plan'                 => $s->relationLoaded('plan') && $s->plan ? self::plan($s->plan) : null,
            'next_plan_id'         => $s->next_plan_id,
            'subscriber_type'      => $s->subscriber_type,
            'subscriber_id'        => $s->subscriber_id,
            'price'                => self::money($s->price_minor, $s->currency),
            'vat_rate'             => $s->vat_rate,
            'period'               => $s->period,
            'period_days'          => $s->period_days,
            'features'             => $s->features ?? (object) [],
            'trial_ends_at'        => $s->trial_ends_at?->toIso8601String(),
            'current_period_start' => $s->current_period_start?->toIso8601String(),
            'current_period_end'   => $s->current_period_end?->toIso8601String(),
            'cancel_at_period_end' => $s->cancel_at_period_end,
            'cancelled_at'         => $s->cancelled_at?->toIso8601String(),
            'past_due_at'          => $s->past_due_at?->toIso8601String(),
            'auto_renew'           => $s->payment_card_id !== null && config('subscriptions.renewal') === 'auto',
            'created_at'           => $s->created_at?->toIso8601String(),
        ] + ($admin ? ['payer_id' => $s->payer_id, 'commission_percent' => $s->commission_percent, 'retry_count' => $s->retry_count, 'next_retry_at' => $s->next_retry_at?->toIso8601String(), 'expired_at' => $s->expired_at?->toIso8601String()] : []);
    }
}
