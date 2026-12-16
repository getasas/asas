<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Support;

/** The names of the module's request fields in validation messages, in the request's language. One list for every endpoint. */
final class FieldNames
{
    /** @return array<string, string> */
    public static function all(): array
    {
        return [
            'plan_id'            => __('Plan'),
            'coupon_code'        => __('Coupon code'),
            'subscriber'         => __('Subscriber'),
            'subscriber_type'    => __('Subscriber type'),
            'subscriber_id'      => __('Subscriber'),
            'provider_id'        => __('Provider'),
            'save_card'          => __('Save card'),
            'consent'            => __('Consent to later charges'),
            'status'             => __('Status'),
            'per_page'           => __('Items per page'),
            'name_ar'            => __('Arabic name'),
            'name_en'            => __('English name'),
            'description_ar'     => __('Arabic description'),
            'description_en'     => __('English description'),
            'price_minor'        => __('Price'),
            'period'             => __('Renewal period'),
            'period_days'        => __('Period in days'),
            'trial_days'         => __('Free trial days'),
            'sort_order'         => __('Sort order'),
            'commission_percent' => __('Commission percent'),
            'features'           => __('Features'),
        ];
    }
}
