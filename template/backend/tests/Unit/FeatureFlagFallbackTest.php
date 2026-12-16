<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\FeatureFlags\FeatureFlagServiceInterface;
use App\Infrastructure\FeatureFlags\NullFeatureFlagService;
use Tests\TestCase;

final class FeatureFlagFallbackTest extends TestCase
{
    public function test_contract_always_resolves_so_callers_never_fail(): void
    {
        $this->assertInstanceOf(FeatureFlagServiceInterface::class, app(FeatureFlagServiceInterface::class));
    }

    public function test_null_service_has_every_flag_off(): void
    {
        $service = new NullFeatureFlagService;

        $this->assertFalse($service->isEnabled('anything'));
        $this->assertSame([], $service->getAllFlags());
        $service->invalidate();
    }
}
