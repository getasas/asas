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
 * HyperPay (OPP) COPYandPAY. Creating a checkout returns a checkout id, not a redirect URL:
 * the client app loads `client.widget_script` and renders the payment form for `client.checkout_id`.
 * Amounts are major-unit decimal strings. Webhook: AES-256-GCM encrypted body (hex), headers
 * `x-initialization-vector` and `x-authentication-tag` (hex), key = HYPERPAY_WEBHOOK_KEY (hex).
 * A body that does not authenticate against the tag is rejected, which is the signature check.
 */
final class HyperPayDriver extends AbstractDriver
{
    /** Result codes: success, then "still pending", everything else is a failure. */
    private const SUCCESS = '/^(000\.000\.|000\.100\.1|000\.[36]|000\.400\.0[^3]|000\.400\.100)/';

    private const PENDING = '/^(000\.200|800\.400\.5|100\.400\.500|700\.400\.580)/';

    public function name(): string
    {
        return 'hyperpay';
    }

    private function auth(): PendingRequest
    {
        return $this->client()->withToken($this->required('access_token'));
    }

    public function createPayment(Payment $payment): PaymentResult
    {
        $data = $this->send($this->auth(), 'POST', $this->baseUrl().'/v1/checkouts', array_filter([
            'entityId'              => $this->required('entity_id'),
            'amount'                => $payment->money()->toMajorString(),
            'currency'              => $payment->currency,
            'paymentType'           => 'DB',
            'merchantTransactionId' => $payment->reference,
            'customer.email'        => $payment->user?->email,
        ], fn ($v) => $v !== null), form: true);

        if (! isset($data['id'])) {
            throw new GatewayError($this->name(), 'Checkout response without id');
        }

        $id = (string) $data['id'];

        return new PaymentResult(PaymentStatus::Pending, $id, null, null, [
            'client' => ['checkout_id' => $id, 'widget_script' => $this->baseUrl().'/v1/paymentWidgets.js?checkoutId='.$id, 'return_url' => $this->returnUrl()],
        ]);
    }

    public function fetchStatus(Payment $payment): PaymentResult
    {
        $data = $this->send($this->auth(), 'GET', $this->baseUrl().'/v1/checkouts/'.$payment->gateway_reference.'/payment', ['entityId' => $this->required('entity_id')], tolerateError: true);

        $code = $data['result']['code'] ?? null;

        if (! is_string($code)) {
            throw new GatewayError($this->name(), 'Status response without result code');
        }

        return new PaymentResult(self::map($code), $payment->gateway_reference, null, $this->majorMoney($data['amount'] ?? null, $data['currency'] ?? null));
    }

    public function parseWebhook(string $rawBody, array $headers): WebhookEvent
    {
        $key = self::unhex($this->required('webhook_key'));
        $iv  = self::unhex($headers['x-initialization-vector'] ?? '');
        $tag = self::unhex($headers['x-authentication-tag'] ?? '');
        $raw = self::unhex(trim($rawBody));

        if ($key === null || $iv === null || $tag === null || $raw === null) {
            throw new InvalidWebhookSignature;
        }

        $plain = openssl_decrypt($raw, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        $data  = $plain === false ? null : json_decode($plain, true);

        if (! is_array($data) || ! is_array($data['payload'] ?? null) || ! isset($data['payload']['id'])) {
            throw new InvalidWebhookSignature;
        }

        $payload = $data['payload'];

        return new WebhookEvent((string) $payload['id'], $data['type'] ?? null, isset($payload['ndc']) ? (string) $payload['ndc'] : null, self::map($payload['result']['code'] ?? null), $data);
    }

    /** Hex to bytes without warnings; null for empty, odd-length or non-hex input. */
    private static function unhex(string $hex): ?string
    {
        return $hex !== '' && strlen($hex) % 2 === 0 && ctype_xdigit($hex) ? (string) hex2bin($hex) : null;
    }

    public static function map(mixed $code): PaymentStatus
    {
        $code = (string) $code;

        return match (true) {
            preg_match(self::SUCCESS, $code) === 1 => PaymentStatus::Paid,
            preg_match(self::PENDING, $code) === 1 => PaymentStatus::Pending,
            default                                => PaymentStatus::Failed,
        };
    }
}
