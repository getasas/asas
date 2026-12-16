<?php

declare(strict_types=1);

namespace Modules\Payments\Contracts;

use Modules\Payments\Enums\Feature;
use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Exceptions\InvalidWebhookSignature;
use Modules\Payments\Exceptions\NotSupported;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentCard;
use Modules\Payments\Models\PaymentRefund;
use Modules\Payments\Support\PaymentResult;
use Modules\Payments\Support\RefundResult;
use Modules\Payments\Support\WebhookEvent;

interface GatewayDriver
{
    /** Config key and URL segment, e.g. "stripe". */
    public function name(): string;

    /** Start a payment at the gateway. Returns the gateway reference and where to send the customer. */
    public function createPayment(Payment $payment): PaymentResult;

    /** Ask the gateway for the current status of a payment that already has a gateway reference. */
    public function fetchStatus(Payment $payment): PaymentResult;

    /**
     * Verify the signature and decode a webhook.
     *
     * @param  array<string, string>  $headers  lower-case header name => first value
     *
     * @throws InvalidWebhookSignature
     */
    public function parseWebhook(string $rawBody, array $headers): WebhookEvent;

    /**
     * True when the service must call fetchStatus() before trusting a webhook (every real gateway).
     * Only the stub, which has nothing to ask, returns false.
     */
    public function confirmsByFetch(): bool;

    /** Whether this driver implements a feature. Every driver supports Feature::Pay. */
    public function supports(Feature $feature): bool;

    /**
     * Capture an authorized payment in full (payments.capture = manual). Returns the gateway's status after it.
     *
     * @throws NotSupported when the driver cannot capture
     * @throws GatewayError when refused (4xx) or no clear answer (in doubt: the service fetches the status)
     */
    public function capture(Payment $payment): PaymentResult;

    /**
     * Release an authorized payment without taking the money.
     *
     * @throws NotSupported when the driver cannot void
     * @throws GatewayError as for capture
     */
    public function void(Payment $payment): PaymentResult;

    /**
     * Refund `$refund->amount` of a paid payment. Called outside any transaction, once per refund row;
     * a driver whose gateway takes an idempotency key sends `$refund->reference`.
     *
     * @throws NotSupported when the driver cannot refund
     * @throws GatewayError when the gateway refused (4xx: the refund failed) or did not answer (in doubt)
     */
    public function refund(Payment $payment, PaymentRefund $refund): RefundResult;

    /**
     * Look up one refund at the gateway by `$refund->gateway_refund_id` (payments:resolve-refund). Null when the
     * driver cannot look refunds up or the refund has no gateway id: the service then reads the payment's refunded total.
     *
     * @throws GatewayError when the gateway does not answer
     */
    public function fetchRefund(Payment $payment, PaymentRefund $refund): ?RefundResult;

    /**
     * Charge a saved card with the customer absent (Feature::ChargeSaved), for the amount and reference of `$payment`
     * (a row the service already created). Returns the gateway's status: paid, failed (declined) or pending.
     *
     * @throws NotSupported when the driver cannot charge a saved card
     * @throws GatewayError when refused (4xx: nothing was charged) or no clear answer (in doubt)
     */
    public function chargeSaved(Payment $payment, PaymentCard $card): PaymentResult;
}
