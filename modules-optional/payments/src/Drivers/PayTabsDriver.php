<?php

declare(strict_types=1);

namespace Modules\Payments\Drivers;

use Illuminate\Http\Client\PendingRequest;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Exceptions\InvalidWebhookSignature;
use Modules\Payments\Models\Payment;
use Modules\Payments\Support\PaymentResult;
use Modules\Payments\Support\WebhookEvent;

/**
 * PayTabs hosted payment page. The server key goes in the `authorization` header, amounts are major-unit numbers.
 * Webhook authenticity: header `signature` = HMAC-SHA256(server key) of the raw body, hex.
 */
final class PayTabsDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'paytabs';
    }

    private function auth(): PendingRequest
    {
        return $this->client()->withHeaders(['authorization' => $this->required('server_key')]);
    }

    public function createPayment(Payment $payment): PaymentResult
    {
        $data = $this->send($this->auth(), 'POST', $this->baseUrl().'/payment/request', [
            'profile_id'       => (int) $this->required('profile_id'),
            'tran_type'        => 'sale',
            'tran_class'       => 'ecom',
            'cart_id'          => $payment->reference,
            'cart_description' => $payment->meta['description'] ?? 'Payment '.$payment->reference,
            'cart_currency'    => $payment->currency,
            'cart_amount'      => (float) $payment->money()->toMajorString(),
            'callback'         => $this->webhookUrl(),
            'return'           => $this->returnUrl(),
        ]);

        if (! isset($data['tran_ref'], $data['redirect_url'])) {
            throw new GatewayError($this->name(), 'Request response without tran_ref or redirect_url');
        }

        return new PaymentResult(PaymentStatus::Pending, (string) $data['tran_ref'], (string) $data['redirect_url']);
    }

    public function fetchStatus(Payment $payment): PaymentResult
    {
        $data = $this->send($this->auth(), 'POST', $this->baseUrl().'/payment/query', [
            'profile_id' => (int) $this->required('profile_id'),
            'tran_ref'   => $payment->gateway_reference,
        ]);

        return new PaymentResult(self::map($data['payment_result']['response_status'] ?? null), $payment->gateway_reference, null, $this->majorMoney($data['cart_amount'] ?? null, $data['cart_currency'] ?? null));
    }

    public function parseWebhook(string $rawBody, array $headers): WebhookEvent
    {
        if (! hash_equals(hash_hmac('sha256', $rawBody, $this->required('server_key')), strtolower($headers['signature'] ?? ''))) {
            throw new InvalidWebhookSignature;
        }

        $data = json_decode($rawBody, true);

        if (! is_array($data) || ! isset($data['tran_ref'])) {
            throw new InvalidWebhookSignature;
        }

        $status = $data['payment_result']['response_status'] ?? '';

        return new WebhookEvent($data['tran_ref'].':'.$status, 'payment', (string) $data['tran_ref'], self::map($status), $data);
    }

    public static function map(mixed $status): PaymentStatus
    {
        return match ($status) {
            'A'                => PaymentStatus::Paid,
            'D', 'E', 'V', 'X' => PaymentStatus::Failed,
            default            => PaymentStatus::Pending, // H (hold), P (pending)
        };
    }
}
