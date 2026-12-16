<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests;

use App\Models\Permission;
use App\Models\User;
use App\Support\Auth\PermissionSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Wallet\Services\WalletService;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class WalletAdminAdjustTest extends TestCase
{
    use RefreshDatabase;

    private User $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();

        $this->target = User::query()->create(['full_name' => 'Target', 'email' => 'target@example.test', 'is_active' => true, 'user_type' => 'client']);
    }

    private function actingAsType(string $type): void
    {
        $user = User::query()->create(['full_name' => $type, 'email' => "{$type}@example.test", 'is_active' => true, 'user_type' => $type]);

        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $this->withToken(JWTAuth::fromUser($user));
    }

    private function adjust(array $body, ?string $key = 'adjust-key-0001')
    {
        return $this->postJson("/api/v1/admin/users/{$this->target->getKey()}/wallet/adjust", $body, $key ? ['Idempotency-Key' => $key] : []);
    }

    public function test_route_is_registered_for_permission_sync(): void
    {
        $this->assertContains('admin.wallet.adjust', PermissionSync::routeNames());

        Artisan::call('permissions:sync');

        $this->assertTrue(Permission::query()->where('route_name', 'admin.wallet.adjust')->exists());
    }

    public function test_a_user_without_the_permission_gets_403(): void
    {
        $this->actingAsType('supervisor');

        $this->adjust(['amount' => 100, 'direction' => 'credit', 'reason' => 'gift'])->assertForbidden();
        $this->assertSame(0, LedgerEntry::query()->count());
    }

    public function test_a_guest_gets_401(): void
    {
        $this->adjust(['amount' => 100, 'direction' => 'credit', 'reason' => 'gift'])->assertUnauthorized();
    }

    public function test_super_admin_credits_with_an_idempotency_key(): void
    {
        $this->actingAsType('super_admin');

        $this->adjust(['amount' => 1500, 'direction' => 'credit', 'reason' => 'goodwill'])
            ->assertOk()
            ->assertJsonPath('data.type', 'credit')
            ->assertJsonPath('data.amount', 1500)
            ->assertJsonPath('data.balance_after', 1500)
            ->assertJsonPath('data.amount_major', '15.00');

        $row = LedgerEntry::query()->firstOrFail();
        $this->assertSame('adjust-key-0001', substr($row->meta['reference'], strlen('adjust:')));
        $this->assertSame('goodwill', $row->description);
        $this->assertSame('admin_adjust', $row->meta['source']);
    }

    public function test_amount_major_decimal_string_is_accepted(): void
    {
        $this->actingAsType('super_admin');

        $this->adjust(['amount_major' => '12.50', 'direction' => 'credit', 'reason' => 'bonus'])
            ->assertOk()
            ->assertJsonPath('data.amount', 1250);
    }

    public function test_missing_idempotency_key_is_rejected(): void
    {
        $this->actingAsType('super_admin');

        $this->adjust(['amount' => 100, 'direction' => 'credit', 'reason' => 'gift'], key: null)->assertStatus(422);
        $this->assertSame(0, LedgerEntry::query()->count());
    }

    public function test_replay_with_the_same_key_returns_the_same_result_and_one_row(): void
    {
        $this->actingAsType('super_admin');
        $body = ['amount' => 700, 'direction' => 'credit', 'reason' => 'refund of fee'];

        $first  = $this->adjust($body)->assertOk();
        $second = $this->adjust($body)->assertOk()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, LedgerEntry::query()->count());
        $this->assertSame(700, app(WalletService::class)->balance($this->target)->minor);
    }

    public function test_the_same_key_with_another_amount_is_refused(): void
    {
        $this->actingAsType('super_admin');

        $this->adjust(['amount' => 700, 'direction' => 'credit', 'reason' => 'first'])->assertOk();
        $this->adjust(['amount' => 800, 'direction' => 'credit', 'reason' => 'first'])->assertStatus(422);

        $this->assertSame(700, app(WalletService::class)->balance($this->target)->minor);
    }

    public function test_overdraft_returns_a_422_envelope_and_changes_nothing(): void
    {
        $this->actingAsType('super_admin');
        app(WalletService::class)->credit($this->target, 100, 'seed');

        $this->adjust(['amount' => 101, 'direction' => 'debit', 'reason' => 'correction'], 'debit-key-0001')
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.error_code', 'WALLET_INSUFFICIENT_FUNDS');

        $this->assertSame(100, app(WalletService::class)->balance($this->target)->minor);
        $this->assertSame(1, LedgerEntry::query()->count());
    }

    public function test_validation_is_strict(): void
    {
        $this->actingAsType('super_admin');

        $bad = [
            ['amount' => 0, 'direction' => 'credit', 'reason' => 'gift'],
            ['amount' => -5, 'direction' => 'credit', 'reason' => 'gift'],
            ['amount' => 1.5, 'direction' => 'credit', 'reason' => 'gift'],
            ['amount' => 'abc', 'direction' => 'credit', 'reason' => 'gift'],
            ['amount' => 100, 'direction' => 'sideways', 'reason' => 'gift'],
            ['amount' => 100, 'direction' => 'credit'],
            ['amount' => 100, 'direction' => 'credit', 'reason' => str_repeat('x', 256)],
            ['direction' => 'credit', 'reason' => 'gift'],
            ['amount' => 100, 'amount_major' => '1.00', 'direction' => 'credit', 'reason' => 'gift'],
            ['amount_major' => '1.005', 'direction' => 'credit', 'reason' => 'gift'],
            ['amount_major' => '0.00', 'direction' => 'credit', 'reason' => 'gift'],
            ['amount_major' => '1e3', 'direction' => 'credit', 'reason' => 'gift'],
            ['amount' => 9_000_000_000_000_001, 'direction' => 'credit', 'reason' => 'gift'],
        ];

        foreach ($bad as $i => $body) {
            $this->adjust($body, "bad-key-{$i}-00000")->assertStatus(422);
        }

        $this->assertSame(0, LedgerEntry::query()->count());
    }

    public function test_unknown_user_is_404(): void
    {
        $this->actingAsType('super_admin');

        $this->postJson('/api/v1/admin/users/999999/wallet/adjust', ['amount' => 1, 'direction' => 'credit', 'reason' => 'gift'], ['Idempotency-Key' => 'missing-user-0001'])
            ->assertNotFound();
    }
}
