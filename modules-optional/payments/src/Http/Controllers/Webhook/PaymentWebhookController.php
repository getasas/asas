<?php

declare(strict_types=1);

namespace Modules\Payments\Http\Controllers\Webhook;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Payments\Services\PaymentService;

/**
 * No auth: the driver verifies the signature of the raw body. Status and amount in the body are never trusted on their own.
 * Answers 200 for duplicates and unknown payments so the gateway stops retrying; 400 for a bad signature.
 */
class PaymentWebhookController
{
    public function __construct(private readonly PaymentService $payments) {}

    public function __invoke(Request $request, string $driver): JsonResponse
    {
        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower((string) $name)] = (string) ($values[0] ?? '');
        }

        $result = $this->payments->handleWebhook($driver, $request->getContent(), $headers);

        // in_flight: another delivery is running this event; a non-2xx makes the gateway deliver it again later.
        return $result === 'in_flight'
            ? json(['result' => $result], __('Already being processed.'), 'error', 409)
            : json(['result' => $result]);
    }
}
