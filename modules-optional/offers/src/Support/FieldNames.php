<?php

declare(strict_types=1);

namespace Modules\Offers\Support;

/** The names of the module's request fields in validation messages, in the request's language. One list for every endpoint. */
final class FieldNames
{
    /** @return array<string, string> */
    public static function all(): array
    {
        return [
            'name_ar'        => __('Arabic name'),
            'name_en'        => __('English name'),
            'description_ar' => __('Arabic description'),
            'description_en' => __('English description'),
            'discount_type'  => __('Discount type'),
            'percent'        => __('Discount percent'),
            'amount'         => __('Discount amount'),
            'starts_at'      => __('Start time'),
            'ends_at'        => __('End time'),
            'max_uses'       => __('Use limit'),
            'is_active'      => __('Active'),
            'service_ids'    => __('Services'),
            'service_ids.*'  => __('Service'),
            'service_id'     => __('Service'),
            'provider_id'    => __('Provider'),
            'status'         => __('Status'),
            'reason'         => __('Reason'),
            'per_page'       => __('Items per page'),
        ];
    }
}
