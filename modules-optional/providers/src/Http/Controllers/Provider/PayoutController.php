<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Controllers\Provider;

use Illuminate\Http\JsonResponse;
use Modules\Providers\Http\Requests\BankDetailsRequest;
use Modules\Providers\Models\Provider;
use Modules\Providers\Services\ProviderService;

/** Bank and payout details: owner only (payout.view, payout.edit), changes always wait for an admin. */
class PayoutController
{
    public function __construct(private readonly ProviderService $providers) {}

    /** The IBAN is masked to its last four characters; the full value is only in the encrypted column. */
    public function show(Provider $provider): JsonResponse
    {
        $bank    = $provider->bankDetails();
        $pending = $provider->pendingApproval()->first();

        return json([
            'bank' => $bank === null ? null : [
                'iban'         => str_repeat('*', max(0, strlen((string) $bank['iban']) - 4)).substr((string) $bank['iban'], -4),
                'account_name' => $bank['account_name'] ?? null,
                'bank_name'    => $bank['bank_name']    ?? null,
            ],
            'gateway_connected' => $provider->gateway_destination_id !== null,
            'pending_change'    => $pending                          !== null && array_key_exists(Provider::BANK_FIELD, $pending->proposed),
        ]);
    }

    public function update(BankDetailsRequest $request, Provider $provider): JsonResponse
    {
        $this->providers->requestBankChange($provider, $request->user(), $request->validated());

        return json(null, __('The new bank details wait for approval. The current ones stay in use until then.'), 'success', 202);
    }
}
