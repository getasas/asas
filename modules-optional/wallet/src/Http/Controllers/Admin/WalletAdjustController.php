<?php

declare(strict_types=1);

namespace Modules\Wallet\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Modules\Wallet\Http\Requests\AdjustWalletRequest;
use Modules\Wallet\Http\Resources\WalletTransactionResource;
use Modules\Wallet\Services\WalletService;

class WalletAdjustController
{
    public function __construct(private readonly WalletService $wallets) {}

    public function __invoke(AdjustWalletRequest $request, User $user): JsonResponse
    {
        // The reference comes from the Idempotency-Key, so a retry after the replay cache
        // expired still cannot apply the adjustment twice (the ledger key is unique).
        $reference = 'adjust:'.$request->header('Idempotency-Key');
        $wallet    = $this->wallets->walletFor($user);
        $amount    = $request->minor($wallet->currency);
        $meta      = ['source' => 'admin_adjust', 'admin_id' => $request->user()->getKey()];
        $reason    = (string) $request->validated('reason');

        $line = $request->validated('direction') === AdjustWalletRequest::CREDIT
            ? $this->wallets->credit($user, $amount, $reference, $reason, $meta)
            : $this->wallets->debit($user, $amount, $reference, $reason, $meta);

        return json((new WalletTransactionResource($line))->currency($wallet->currency), __('Wallet adjusted.'));
    }
}
