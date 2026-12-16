<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Controllers\Provider;

use Illuminate\Http\JsonResponse;
use Modules\Providers\Models\Provider;
use Modules\Providers\Services\ProviderMoney;

/** What the provider earned and what it owes the platform, read from the ledger. The platform holds no balance. */
class EarningsController
{
    public function __construct(private readonly ProviderMoney $money) {}

    public function show(Provider $provider): JsonResponse
    {
        $earnings = $this->money->earnings($provider);
        $owes     = $this->money->owes($provider);
        $net      = $earnings->subtract($owes);

        return json([
            'currency' => $earnings->currency,
            'earnings' => ['minor' => $earnings->minor, 'amount' => $earnings->toMajorString()],
            'owes'     => ['minor' => $owes->minor, 'amount' => $owes->toMajorString()],
            // What is left after the debt is taken from the earnings (negative when the debt is larger).
            'net'      => ['minor' => $net->minor, 'amount' => $net->toMajorString()],
        ]);
    }
}
