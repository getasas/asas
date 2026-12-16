<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\Audit\AuditServiceInterface;
use App\Infrastructure\Audit\NullAuditService;
use Illuminate\Database\Eloquent\Model;
use Tests\TestCase;

final class AuditFallbackTest extends TestCase
{
    public function test_contract_always_resolves_so_callers_never_fail(): void
    {
        $this->assertInstanceOf(AuditServiceInterface::class, app(AuditServiceInterface::class));
    }

    public function test_null_service_accepts_every_call_and_records_nothing(): void
    {
        $service = new NullAuditService;

        $model = new class extends Model {};

        $service->logChange($model);
        $service->logDeletion($model);
        $service->logAdminAction('x', ['a' => 1]);

        $this->addToAssertionCount(1);
    }
}
