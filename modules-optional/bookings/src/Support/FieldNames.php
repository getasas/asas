<?php

declare(strict_types=1);

namespace Modules\Bookings\Support;

/** The names of the module's request fields in validation messages, in the request's language. One list for every endpoint. */
final class FieldNames
{
    /** @return array<string, string> */
    public static function all(): array
    {
        return [
            'provider_id'       => __('Provider'),
            'customer_id'       => __('Customer'),
            'service_ids'       => __('Services'),
            'service_ids.*'     => __('Service'),
            'starts_at'         => __('Start time'),
            'date'              => __('Date'),
            'from'              => __('From date'),
            'to'                => __('To date'),
            'notes'             => __('Notes'),
            'coupon_code'       => __('Coupon code'),
            'reason'            => __('Reason'),
            'status'            => __('Status'),
            'scope'             => __('Period'),
            'per_page'          => __('Items per page'),
            'hours'             => __('Working hours'),
            'hours.*.weekday'   => __('Day of the week'),
            'hours.*.opens'     => __('Opening time'),
            'hours.*.closes'    => __('Closing time'),
            'days_off'          => __('Days off'),
            'days_off.*.date'   => __('Day off date'),
            'days_off.*.reason' => __('Day off reason'),
            'capacity'          => __('Capacity'),
            'name_ar'           => __('Arabic name'),
            'name_en'           => __('English name'),
            'description_ar'    => __('Arabic description'),
            'description_en'    => __('English description'),
            'category_id'       => __('Category'),
            'duration_minutes'  => __('Duration in minutes'),
            'price'             => __('Price'),
            'is_active'         => __('Active'),
            'sort_order'        => __('Sort order'),
        ];
    }
}
