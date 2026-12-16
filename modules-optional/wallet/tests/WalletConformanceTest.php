<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ledger\Testing\LedgerConformance;
use Modules\Ledger\Testing\TestOwner;
use Modules\Wallet\Services\WalletService;
use Tests\TestCase;

/** Every module that moves money passes the ledger conformance checks (docs/MODULE-CONVENTIONS.md). */
final class WalletConformanceTest extends TestCase
{
    use LedgerConformance, RefreshDatabase;

    protected function conformancePost(string $key): void
    {
        app(WalletService::class)->credit(TestOwner::make(1), 2500, $key, 'conformance');
    }
}
