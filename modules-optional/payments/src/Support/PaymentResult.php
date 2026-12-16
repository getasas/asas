<?php

declare(strict_types=1);

namespace Modules\Payments\Support;

use App\Support\Money;
use Modules\Payments\Enums\PaymentStatus;

/** What a driver learned from the gateway about one payment. Built by the driver, never from client input. */
final class PaymentResult
{
    /**
     * @param  Money|null  $amount  the amount the gateway says it handled, when it tells us; checked against ours
     * @param  array<string, mixed>  $meta  small, safe extras kept on the payment (never secrets or card data)
     * @param  int|null  $refundedMinor  the total the gateway says was refunded, when it tells us; refunds made outside
     *                                   the app (gateway dashboard) are recorded from it
     * @param  int|null  $feeMinor  the fee the gateway kept on this payment, when it reports one (posted when it is paid)
     * @param  CardData|null  $card  the card the payment was made with, when the customer asked to save it and the payment is paid
     */
    public function __construct(
        public readonly PaymentStatus $status,
        public readonly ?string $gatewayReference = null,
        public readonly ?string $redirectUrl = null,
        public readonly ?Money $amount = null,
        public readonly array $meta = [],
        public readonly ?int $refundedMinor = null,
        public readonly ?int $feeMinor = null,
        public readonly ?CardData $card = null,
    ) {}
}
