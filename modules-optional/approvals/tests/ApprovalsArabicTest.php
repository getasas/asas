<?php

declare(strict_types=1);

namespace Modules\Approvals\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Approvals\Approvals;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Approvals\Testing\TestItem;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/** Approvals answers in Arabic when the request asks for it: its lines come from the module's lang/ar.json. */
final class ApprovalsArabicTest extends TestCase
{
    use RefreshDatabase;

    private ApprovalRequest $request;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        $this->seed();

        $this->request = app(Approvals::class)->submit(TestItem::make(), ['name' => 'New name']);
    }

    private function approve(array $headers)
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $admin = User::where('email', 'admin@info.com')->firstOrFail();

        return $this->withToken(JWTAuth::fromUser($admin))->postJson("/api/v1/admin/approvals/{$this->request->id}/approve", [], $headers);
    }

    public function test_approve_and_a_second_approve_answer_in_arabic(): void
    {
        $this->approve(['Accept-Language' => 'ar'])->assertOk()->assertJsonPath('message', 'تمت الموافقة على الطلب بنجاح.');
        $this->approve(['Accept-Language' => 'ar'])->assertStatus(409)->assertJsonPath('message', 'تم البت في هذا الطلب مسبقًا.');
        $this->approve([])->assertStatus(409)->assertJsonPath('message', 'This request was already decided.');
    }
}
