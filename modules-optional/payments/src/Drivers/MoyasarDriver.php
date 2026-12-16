<?php

declare(strict_types=1);

namespace Modules\Payments\Drivers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Str;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Enums\RefundStatus;
use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Exceptions\InvalidWebhookSignature;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentCard;
use Modules\Payments\Models\PaymentRefund;
use Modules\Payments\Support\CardData;
use Modules\Payments\Support\PaymentResult;
use Modules\Payments\Support\RefundResult;
use Modules\Payments\Support\WebhookEvent;
use Ramsey\Uuid\Uuid;

/**
 * Moyasar: hosted invoice (auto capture) or the Moyasar form with manual capture (payments API). Basic auth with the secret key, amounts in minor units.
 * Webhook authenticity: the `secret_token` field of the body must equal MOYASAR_WEBHOOK_SECRET.
 */
final class MoyasarDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'moyasar';
    }

    private function auth(): PendingRequest
    {
        return $this->client()->withBasicAuth($this->required('secret_key'), '');
    }

    public const FEATURES = ['pay', 'refund', 'capture', 'charge_saved'];

    /** Our methods to the Moyasar form's: card and mada are both `creditcard`. */
    private const FORM_METHODS = ['card' => 'creditcard', 'mada' => 'creditcard', 'applepay' => 'applepay', 'stcpay' => 'stcpay'];

    public function createPayment(Payment $payment): PaymentResult
    {
        // Invoices can neither authorize only nor save a card: both go through the Moyasar form (the payments API).
        $save = (bool) ($payment->meta['save_card'] ?? false);

        return $this->manualCapture() || $save ? $this->authorizeOnly($payment, $save) : $this->invoice($payment);
    }

    /**
     * Manual capture: invoices cannot authorize only, so no call is made here. The client opens the Moyasar form with
     * the returned config (`client`): it creates the payment with our `given_id`, which becomes the Moyasar payment id
     * and our gateway reference, with `manual: true` so it stops at `authorized`. stcpay has no manual mode and is left out.
     * Passing `given_id` through the form is written from the API docs and not yet checked against the sandbox.
     */
    private function authorizeOnly(Payment $payment, bool $save = false): PaymentResult
    {
        $givenId = (string) Str::uuid();
        $methods = [];

        foreach (array_map('trim', explode(',', (string) config('payments.methods'))) as $method) {
            if (isset(self::FORM_METHODS[$method]) && $method !== 'stcpay') {
                $methods[self::FORM_METHODS[$method]] = true;
            }
        }

        return new PaymentResult(PaymentStatus::Pending, $givenId, null, null, [
            'moyasar_flow' => 'payment',
            'client'       => [
                'type'                => 'moyasar_form',
                'publishable_api_key' => $this->required('publishable_key'),
                'given_id'            => $givenId,
                'amount'              => $payment->amount,
                'currency'            => $payment->currency,
                'description'         => $payment->meta['description'] ?? 'Payment '.$payment->reference,
                'callback_url'        => $this->returnUrl(),
                'methods'             => array_keys($methods),
                'credit_card'         => ['manual' => $this->manualCapture()] + ($save ? ['save_card' => true] : []),
                'apple_pay'           => ['manual' => $this->manualCapture()],
                'metadata'            => ['reference' => $payment->reference],
            ],
        ]);
    }

    private function invoice(Payment $payment): PaymentResult
    {
        $data = $this->send($this->auth(), 'POST', $this->baseUrl().'/invoices', [
            'amount'       => $payment->amount,
            'currency'     => $payment->currency,
            'description'  => $payment->meta['description'] ?? 'Payment '.$payment->reference,
            'callback_url' => $this->webhookUrl(),
            'success_url'  => $this->returnUrl(),
            'back_url'     => $this->returnUrl(),
            'metadata'     => ['reference' => $payment->reference],
        ]);

        if (! isset($data['id'], $data['url'])) {
            throw new GatewayError($this->name(), 'Invoice response without id or url');
        }

        return new PaymentResult(PaymentStatus::Pending, (string) $data['id'], (string) $data['url']);
    }

    /**
     * The invoice status, plus the id and refunded total of the payment made on it (the invoice's `payments` list):
     * refunds go to that payment id. Not yet checked against a Moyasar sandbox (see the README runbook).
     */
    public function fetchStatus(Payment $payment): PaymentResult
    {
        if (($payment->meta['moyasar_flow'] ?? null) === 'payment') {
            return $this->paymentResult($this->send($this->auth(), 'GET', $this->paymentUrl($payment)), $payment);
        }

        $data   = $this->send($this->auth(), 'GET', $this->baseUrl().'/invoices/'.$payment->gateway_reference);
        $paid   = self::settledPayment($data['payments'] ?? null);
        $meta   = isset($paid['id']) && is_string($paid['id']) ? ['moyasar_payment_id' => $paid['id']] : [];
        $refund = is_numeric($paid['refunded'] ?? null) ? (int) $paid['refunded'] : null;

        return new PaymentResult(self::map($data['status'] ?? null), $payment->gateway_reference, null, $this->minorMoney($data['amount'] ?? null, $data['currency'] ?? null), $meta, $refund);
    }

    /** POST /payments/{id}/capture: the full authorized amount. Only for payments made with manual capture. */
    public function capture(Payment $payment): PaymentResult
    {
        return $this->paymentResult($this->send($this->auth(), 'POST', $this->paymentUrl($payment).'/capture'), $payment);
    }

    /** POST /payments/{id}/void: releases the authorization. */
    public function void(Payment $payment): PaymentResult
    {
        return $this->paymentResult($this->send($this->auth(), 'POST', $this->paymentUrl($payment).'/void'), $payment);
    }

    private function paymentUrl(Payment $payment): string
    {
        if (($payment->meta['moyasar_flow'] ?? null) !== 'payment') {
            throw new GatewayError($this->name(), 'Invoice payments cannot be captured or voided', 422);
        }

        return $this->baseUrl().'/payments/'.rawurlencode((string) $payment->gateway_reference);
    }

    /** @param  array<string, mixed>  $data  a Moyasar payment object */
    private function paymentResult(array $data, Payment $payment): PaymentResult
    {
        $status = self::map($data['status'] ?? null);

        return new PaymentResult(
            $status,
            $payment->gateway_reference,
            null,
            $this->minorMoney($data['amount'] ?? null, $data['currency'] ?? null),
            ['moyasar_payment_id' => (string) $payment->gateway_reference],
            is_numeric($data['refunded'] ?? null) ? (int) $data['refunded'] : null,
            null,
            $status === PaymentStatus::Paid && ($payment->meta['save_card'] ?? false) ? self::cardFrom($data) : null,
        );
    }

    /**
     * The card Moyasar saved on a paid payment made with `save_card`: the token in the payment's source, the brand
     * (`company`) and the last four digits of the masked number. Moyasar's source carries no expiry. Null without a token.
     *
     * @param  array<string, mixed>  $data  a Moyasar payment object
     */
    private static function cardFrom(array $data): ?CardData
    {
        $source = is_array($data['source'] ?? null) ? $data['source'] : [];
        $token  = $source['token'] ?? null;

        if (! is_string($token) || $token === '') {
            return null;
        }

        return new CardData(
            $token,
            isset($source['company']) ? strtolower((string) $source['company']) : null,
            isset($source['number']) ? substr(preg_replace('/\D/', '', (string) $source['number']) ?? '', -4) ?: null : null,
        );
    }

    /**
     * Charge a saved card: POST /payments with the token as the source, `3ds: false` (no customer to authenticate) and a
     * `given_id` derived from our reference, so the same reference never makes a second Moyasar payment. A payment that
     * is not paid at once (`initiated`: the bank wants 3-D Secure) is pending here and never completes by itself.
     * Written from Moyasar's public docs and verified with Http::fake only.
     */
    public function chargeSaved(Payment $payment, PaymentCard $card): PaymentResult
    {
        $data = $this->send($this->auth(), 'POST', $this->baseUrl().'/payments', [
            'given_id'     => Uuid::uuid5(Uuid::NAMESPACE_URL, 'payments:'.$payment->reference)->toString(),
            'amount'       => $payment->amount,
            'currency'     => $payment->currency,
            'description'  => $payment->meta['description'] ?? 'Payment '.$payment->reference,
            'callback_url' => $this->webhookUrl(),
            'source'       => ['type' => 'token', 'token' => $card->token, '3ds' => false, 'manual' => false],
            'metadata'     => ['reference' => $payment->reference],
        ]);

        if (! isset($data['id'])) {
            throw new GatewayError($this->name(), 'Payment response without id');
        }

        $result = $this->paymentResult($data, $payment);

        return new PaymentResult($result->status, (string) $data['id'], null, $result->amount, ['moyasar_flow' => 'payment', 'moyasar_payment_id' => (string) $data['id']]);
    }

    /** POST /payments/{id}/refund with the amount in minor units; Moyasar allows partial refunds and takes no idempotency key. */
    public function refund(Payment $payment, PaymentRefund $refund): RefundResult
    {
        $id = $payment->meta['moyasar_payment_id'] ?? $this->fetchStatus($payment)->meta['moyasar_payment_id'] ?? null;

        if (! is_string($id) || $id === '') {
            // Nothing was sent, so the refund clearly did not happen.
            throw new GatewayError($this->name(), 'No Moyasar payment found on this invoice', 422);
        }

        $data = $this->send($this->auth(), 'POST', $this->baseUrl().'/payments/'.rawurlencode($id).'/refund', ['amount' => $refund->amount]);

        // A 2xx answer that does not show the refund is not proof either way: leave it pending for payments:resolve-refund.
        return ($data['status'] ?? null) === 'refunded' || (is_numeric($data['refunded'] ?? null) && (int) $data['refunded'] > 0)
            ? new RefundResult(RefundStatus::Succeeded)
            : new RefundResult(RefundStatus::Pending);
    }

    /**
     * The payment on an invoice that took money (paid, captured, authorized or later refunded), last one wins.
     *
     * @return array<string, mixed>|null
     */
    private static function settledPayment(mixed $payments): ?array
    {
        $found = null;

        foreach (is_array($payments) ? $payments : [] as $item) {
            if (is_array($item) && in_array($item['status'] ?? null, ['paid', 'captured', 'authorized', 'refunded', 'voided'], true)) {
                $found = $item;
            }
        }

        return $found;
    }

    public function parseWebhook(string $rawBody, array $headers): WebhookEvent
    {
        $data = json_decode($rawBody, true);

        if (! is_array($data) || ! hash_equals($this->required('webhook_secret'), (string) ($data['secret_token'] ?? '')) || ! isset($data['id'])) {
            throw new InvalidWebhookSignature;
        }

        $object = is_array($data['data'] ?? null) ? $data['data'] : [];

        return new WebhookEvent((string) $data['id'], $data['type'] ?? null, $object['invoice_id'] ?? $object['id'] ?? null, self::map($object['status'] ?? null), $data);
    }

    public static function map(mixed $status): PaymentStatus
    {
        return match ($status) {
            'paid', 'captured'              => PaymentStatus::Paid,
            'authorized'                    => PaymentStatus::Authorized,
            'voided'                        => PaymentStatus::Voided,
            'failed', 'expired', 'canceled' => PaymentStatus::Failed,
            'refunded'                      => PaymentStatus::Refunded,
            default                         => PaymentStatus::Pending,
        };
    }
}
