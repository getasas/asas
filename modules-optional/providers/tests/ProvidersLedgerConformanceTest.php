<?php

declare(strict_types=1);

namespace Modules\Providers\Tests;

use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Line;
use Modules\Ledger\Platform;
use Modules\Ledger\Support\Allocator;
use Modules\Ledger\Testing\LedgerConformance;
use Modules\Providers\Models\Provider;
use Tests\TestCase;

/** The kit's money rules (module conventions) against a provider as the ledger owner of its earnings. */
final class ProvidersLedgerConformanceTest extends TestCase
{
    use LedgerConformance, RefreshDatabase;

    protected function conformancePost(string $key): void
    {
        $provider             = Provider::query()->first() ?? Provider::query()->forceCreate(['name_ar' => 'مزود', 'status' => Provider::ACTIVE]);
        [$commission, $share] = $this->conformanceSplit(Money::ofMinor(11500, 'SAR'));

        app(Ledger::class)->post("payment:{$key}:captured", 'payment.captured', [
            Line::debit(new Platform, AccountType::RECEIVABLE, Money::ofMinor(11500, 'SAR')),
            Line::credit($provider, AccountType::EARNINGS, $share),
            Line::credit(new Platform, AccountType::COMMISSION, $commission),
        ], rule: 'rate_part_half_up');
    }

    protected function conformanceSplit(Money $total): array
    {
        $split = Allocator::ratePart($total, '12.5');

        return [$split['part'], $split['rest']];
    }
}
