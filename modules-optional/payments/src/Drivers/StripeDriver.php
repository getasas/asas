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
 * Stripe Checkout Session (hosted page). Bearer secret key, form-encoded, amounts in minor units.
 * Webhook authenticity: header `stripe-signature` `t=<time>,v1=<hmac>` where hmac = HMAC-SHA256(whsec) of "<t>.<raw body>",
 * with a timestamp tolerance. Three-decimal currencies (KWD, BHD, OMR) must be a multiple of 10 minor units at Stripe.
 */
final class StripeDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'stripe';
    }

    private function auth(): PendingRequest
    {
        return $this->client()->withToken($this->required('secret_key'));
    }

    public function createPayment(Payment $payment): PaymentResult
    {
        $data = $this->send($this->auth(), 'POST', $this->baseUrl().'/checkout/sessions', [
            'mode'                => 'payment',
            'client_reference_id' => $payment->reference,
            'success_url'         => $this->returnUrl(),
            'cancel_url'          => $this->returnUrl(),
            'line_items'          => [[
                'quantity'   => 1,
                'price_data' => [
                    'currency'     => strtolower($payment->currency),
                    'unit_amount'  => $payment->amount,
                    'product_data' => ['name' => $payment->meta['description'] ?? 'Payment'],
                ],
            ]],
            'metadata' => ['reference' => $payment->reference],
        ], form: true);

        if (! isset($data['id'], $data['url'])) {
            throw new GatewayError($this->name(), 'Session response without id or url');
        }

        return new PaymentResult(PaymentStatus::Pending, (string) $data['id'], (string) $data['url']);
    }

    public function fetchStatus(Payment $payment): PaymentResult
    {
        $data = $this->send($this->auth(), 'GET', $this->baseUrl().'/checkout/sessions/'.$payment->gateway_reference);

        $status = match (true) {
            ($data['payment_status'] ?? null) === 'paid'    => PaymentStatus::Paid,
            ($data['status'] ?? null)         === 'expired' => PaymentStatus::Failed,
            default                                         => PaymentStatus::Pending,
        };

        return new PaymentResult($status, $payment->gateway_reference, null, $this->minorMoney($data['amount_total'] ?? null, isset($data['currency']) ? strtoupper((string) $data['currency']) : null));
    }

    public function parseWebhook(string $rawBody, array $headers): WebhookEvent
    {
        $secret = $this->required('webhook_secret');
        $parts  = ['v1' => []];

        foreach (explode(',', $headers['stripe-signature'] ?? '') as $pair) {
            [$k, $v] = array_pad(explode('=', trim($pair), 2), 2, '');

            if ($k === 't') {
                $parts['t'] = $v;
            } elseif ($k === 'v1') {
                $parts['v1'][] = $v;
            }
        }

        $t        = $parts['t'] ?? '';
        $expected = hash_hmac('sha256', $t.'.'.$rawBody, $secret);
        $valid    = false;

        foreach ($parts['v1'] as $candidate) {
            $valid = hash_equals($expected, $candidate) || $valid;
        }

        if (! ctype_digit($t) || ! $valid || abs(time() - (int) $t) > (int) ($this->config['tolerance'] ?? 300)) {
            throw new InvalidWebhookSignature;
        }

        $data = json_decode($rawBody, true);

        if (! is_array($data) || ! isset($data['id'])) {
            throw new InvalidWebhookSignature;
        }

        $type      = (string) ($data['type'] ?? '');
        $object    = $data['data']['object'] ?? [];
        $isSession = str_starts_with($type, 'checkout.session.') && is_array($object);

        $status = match (true) {
            ! $isSession                                                                                 => null,
            $type === 'checkout.session.async_payment_succeeded'                                         => PaymentStatus::Paid,
            $type === 'checkout.session.completed' && ($object['payment_status'] ?? '') === 'paid'       => PaymentStatus::Paid,
            in_array($type, ['checkout.session.expired', 'checkout.session.async_payment_failed'], true) => PaymentStatus::Failed,
            default                                                                                      => null,
        };

        return new WebhookEvent((string) $data['id'], $type, $isSession ? ($object['id'] ?? null) : null, $status, $data);
    }
}
