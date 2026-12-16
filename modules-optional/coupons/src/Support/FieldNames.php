<?php

declare(strict_types=1);

namespace Modules\Coupons\Support;

/** The names of the module's request fields in validation messages, in the request's language. One list for every endpoint. */
final class FieldNames
{
    /** @return array<string, string> */
    public static function all(): array
    {
        return [
            'code'              => __('Coupon code'),
            'description'       => __('Description'),
            'kind'              => __('Discount type'),
            'percent'           => __('Discount percent'),
            'amount'            => __('Discount amount'),
            'max_discount'      => __('Largest discount'),
            'min_amount'        => __('Smallest order'),
            'applies_to'        => __('Applies to'),
            'target'            => __('Applies to'),
            'starts_at'         => __('Start time'),
            'ends_at'           => __('End time'),
            'max_uses'          => __('Use limit'),
            'max_uses_per_user' => __('Use limit per person'),
            'is_active'         => __('Active'),
            'per_page'          => __('Items per page'),
        ];
    }
}
