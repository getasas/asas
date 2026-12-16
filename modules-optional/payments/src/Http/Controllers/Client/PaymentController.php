<?php

declare(strict_types=1);

namespace Modules\Payments\Http\Controllers\Client;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Payments\Http\Requests\StorePaymentRequest;
use Modules\Payments\Http\Resources\PaymentResource;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\PaymentService;

class PaymentController
{
    /** Seconds the client waits before sending the same request again when the gateway did not answer. */
    private const IN_DOUBT_RETRY_AFTER = 60;

    public function __construct(private readonly PaymentService $payments) {}

    public function store(StorePaymentRequest $request): JsonResponse
    {
        $user = $request->user();

        // Scoped to the user so two users can never collide on, or read, each other's key.
        $payment = $this->payments->create(
            $request->money(),
            'u'.$user->getKey().':'.$request->header('Idempotency-Key'),
            $user,
            null,
            ['description' => $request->input('description'), 'save_card' => $request->boolean('save_card'), 'consent' => $request->boolean('consent')],
        );

        if ($payment->isInDoubt()) {
            // The gateway did not answer: it may hold a charge. 503 (not stored by the idempotency layer), so the same
            // Idempotency-Key again reaches the service, which looks the charge up. A new key would be a second payment.
            return json(
                ['error_code' => 'PAYMENT_IN_DOUBT', 'payment_id' => $payment->getKey(), 'retry_after' => self::IN_DOUBT_RETRY_AFTER],
                __('The payment gateway did not answer. We are checking whether the payment started; send the same request again in a minute.'),
                'error',
                503,
            )->header('Retry-After', (string) self::IN_DOUBT_RETRY_AFTER);
        }

        return json(new PaymentResource($payment), __('Payment created.'), 'success', 201);
    }

    public function show(Request $request, Payment $payment): JsonResponse
    {
        abort_unless($payment->user_id === $request->user()->getKey(), 404);

        return json(new PaymentResource($payment));
    }
}
