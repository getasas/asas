<?php

declare(strict_types=1);

namespace Modules\Wallet\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Ledger\Models\LedgerLine;

/**
 * One wallet movement: a ledger line of the wallet's account, loaded by WalletService::history()
 * (which adds `balance_after`). Same shape as 0.1. Pass the wallet currency with ->currency().
 *
 * @mixin LedgerLine
 */
class WalletTransactionResource extends JsonResource
{
    private string $currency = '';

    public function currency(string $currency): static
    {
        $this->currency = $currency;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        // customer_credit is credit-normal: a credit line (stored negative) raises the balance.
        $amount       = abs((int) $this->amount);
        $balanceAfter = (int) $this->balance_after;

        return [
            'id'                  => $this->id,
            'type'                => $this->amount < 0 ? 'credit' : 'debit',
            'amount'              => $amount,
            'amount_major'        => Money::ofMinor($amount, $this->currency)->toMajorString(),
            'balance_after'       => $balanceAfter,
            'balance_after_major' => Money::ofMinor($balanceAfter, $this->currency)->toMajorString(),
            'currency'            => $this->currency,
            'reference'           => $this->entry->meta['reference'] ?? null,
            'description'         => $this->entry->description,
            'created_at'          => $this->entry->created_at?->toIso8601String(),
        ];
    }
}
