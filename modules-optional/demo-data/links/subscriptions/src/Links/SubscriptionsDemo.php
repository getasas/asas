<?php

declare(strict_types=1);

namespace Modules\DemoData\Links;

use App\Support\ProjectCurrency;
use Modules\DemoData\Contracts\DemoLink;
use Modules\DemoData\DemoContext;
use Modules\Subscriptions\Models\Plan;

/**
 * demo-data + subscriptions: three plans (monthly with a trial, monthly, yearly), as the admin API makes them.
 * No subscription is made: subscribing starts a payment, and demo data never pays.
 */
final class SubscriptionsDemo implements DemoLink
{
    public function name(): string
    {
        return 'subscriptions';
    }

    public function run(DemoContext $demo): void
    {
        $plans = [
            ['name_ar'        => 'الباقة الأساسية', 'name_en' => 'Basic', 'description_ar' => 'للبداية: حتى 50 حجزا في الشهر.', 'description_en' => 'To start: up to 50 bookings a month.',
                'price_minor' => 9900, 'period' => Plan::MONTHLY, 'trial_days' => 14, 'sort_order' => 1, 'commission_percent' => null, 'features' => ['bookings_per_month' => 50, 'featured' => false]],
            ['name_ar'        => 'الباقة الاحترافية', 'name_en' => 'Pro', 'description_ar' => 'حجوزات بلا حد وظهور مميز وعمولة أقل.', 'description_en' => 'Unlimited bookings, featured listing and a lower commission.',
                'price_minor' => 24900, 'period' => Plan::MONTHLY, 'trial_days' => 0, 'sort_order' => 2, 'commission_percent' => '5.00', 'features' => ['bookings_per_month' => 0, 'featured' => true]],
            ['name_ar'        => 'الباقة السنوية', 'name_en' => 'Pro yearly', 'description_ar' => 'الباقة الاحترافية بسعر سنوي أقل.', 'description_en' => 'Pro for a year at a lower price.',
                'price_minor' => 249000, 'period' => Plan::YEARLY, 'trial_days' => 0, 'sort_order' => 3, 'commission_percent' => '5.00', 'features' => ['bookings_per_month' => 0, 'featured' => true]],
        ];

        foreach ($plans as $values) {
            $plan = new Plan;
            $plan->forceFill($values + ['currency' => ProjectCurrency::code(), 'status' => Plan::ACTIVE, 'period_days' => null])->save();
            $demo->mark($plan);
        }

        $demo->note(count($plans).' subscription plans (no subscription: subscribing pays, and demo data never pays).');
    }
}
