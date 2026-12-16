<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\Settings\AppConfigReaderInterface;
use App\Infrastructure\Settings\NullAppConfigReader;
use Tests\TestCase;

final class AppConfigFallbackTest extends TestCase
{
    public function test_contract_always_resolves_so_bootstrap_never_fails(): void
    {
        $this->assertInstanceOf(AppConfigReaderInterface::class, app(AppConfigReaderInterface::class));
    }

    public function test_null_reader_returns_empty_groups(): void
    {
        $this->assertSame([], (new NullAppConfigReader)->group('ui'));
    }
}
