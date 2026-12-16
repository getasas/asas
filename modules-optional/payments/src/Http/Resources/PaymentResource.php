<?php

declare(strict_types=1);

namespace Modules\Payments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Payments\Models\Payment;

/** @mixin Payment */
class PaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $admin = $request->routeIs('admin.*');

        return [
            'id'                => $this->id,
            'status'            => $this->status->value,
            'amount'            => $this->amount,
            'amount_major'      => $this->money()->toMajorString(),
            'currency'          => $this->currency,
            'driver'            => $this->driver,
            'redirect_url'      => $this->redirect_url,
            'client'            => $this->meta['client'] ?? null, // e.g. HyperPay checkout id and widget script
            'paid_at'           => $this->paid_at?->toIso8601String(),
            'created_at'        => $this->created_at?->toIso8601String(),
            'user_id'           => $this->when($admin, $this->user_id),
            'reference'         => $this->when($admin, $this->reference),
            'gateway_reference' => $this->when($admin, $this->gateway_reference),
            'payable_type'      => $this->when($admin, $this->payable_type),
            'payable_id'        => $this->when($admin, $this->payable_id),
        ];
    }
}
