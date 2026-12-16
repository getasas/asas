<?php

declare(strict_types=1);

namespace Modules\Payments\Support;

use Modules\Payments\Enums\RefundStatus;

/**
 * What a driver learned from the gateway about one refund.
 *
 * `$feeReturnedMinor`: the part of the payment's fee the gateway gave back with this refund; null when it gives
 * nothing back or does not say (then nothing is posted).
 */
final class RefundResult
{
    public function __construct(
        public readonly RefundStatus $status,
        public readonly ?string $gatewayRefundId = null,
        public readonly ?string $error = null,
        public readonly ?int $feeReturnedMinor = null,
    ) {}
}
