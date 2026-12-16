<?php

declare(strict_types=1);

namespace Modules\Wallet\Http\Controllers\Client;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ledger\Models\LedgerLine;
use Modules\Wallet\Http\Resources\WalletTransactionResource;
use Modules\Wallet\Services\WalletService;

class WalletController
{
    public function __construct(private readonly WalletService $wallets) {}

    public function balance(Request $request): JsonResponse
    {
        $money = $this->wallets->balance($request->user());

        return json([
            'balance'       => $money->minor,
            'balance_major' => $money->toMajorString(),
            'currency'      => $money->currency,
        ]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $max     = (int) config('wallet.max_per_page', 100);
        $perPage = max(1, min($max, (int) $request->query('per_page', (string) config('wallet.per_page', 20))));

        $wallet = $this->wallets->walletFor($request->user());
        $page   = $this->wallets->history($wallet)->paginate($perPage);

        return json([
            'items' => $page->getCollection()
                ->map(fn (LedgerLine $line) => (new WalletTransactionResource($line))->currency($wallet->currency)->resolve($request))
                ->all(),
            'meta' => [
                'page'      => $page->currentPage(),
                'per_page'  => $page->perPage(),
                'total'     => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }
}
