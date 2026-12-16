<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Wallet\Services\WalletService;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class WalletClientEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();

        $this->user = User::query()->create(['full_name' => 'Client User', 'email' => 'client@example.test', 'is_active' => true, 'user_type' => 'client']);
    }

    private function fetch(string $path, bool $auth = true)
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $auth
            ? $this->withToken(JWTAuth::fromUser($this->user))->getJson($path)
            : $this->getJson($path);
    }

    public function test_guests_get_401(): void
    {
        $this->fetch('/api/v1/client/wallet', auth: false)->assertStatus(401);
        $this->fetch('/api/v1/client/wallet/transactions', auth: false)->assertStatus(401);
    }

    public function test_balance_shows_minor_and_major_with_currency(): void
    {
        app(WalletService::class)->credit($this->user, 1999, 'topup');

        $this->fetch('/api/v1/client/wallet')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.balance', 1999)
            ->assertJsonPath('data.balance_major', '19.99')
            ->assertJsonPath('data.currency', 'SAR');
    }

    public function test_a_new_user_sees_a_zero_balance(): void
    {
        $this->fetch('/api/v1/client/wallet')->assertOk()->assertJsonPath('data.balance', 0);
    }

    public function test_transactions_are_newest_first_and_only_the_own_ones(): void
    {
        $wallets = app(WalletService::class);
        $wallets->credit($this->user, 100, 'first');
        $wallets->credit($this->user, 200, 'second');

        $other = User::query()->create(['full_name' => 'Other', 'email' => 'other@example.test', 'is_active' => true, 'user_type' => 'client']);
        $wallets->credit($other, 999, 'foreign');

        $response = $this->fetch('/api/v1/client/wallet/transactions')->assertOk();

        $this->assertSame(['second', 'first'], array_column($response->json('data.items'), 'reference'));
        $this->assertSame(2, $response->json('data.meta.total'));
        $this->assertSame('2.00', $response->json('data.items.0.amount_major'));
    }

    public function test_page_size_is_capped(): void
    {
        $wallets = app(WalletService::class);

        foreach (range(1, 5) as $i) {
            $wallets->credit($this->user, 1, "ref-{$i}");
        }

        config(['wallet.max_per_page' => 3]);

        $this->fetch('/api/v1/client/wallet/transactions?per_page=1000')
            ->assertOk()
            ->assertJsonPath('data.meta.per_page', 3)
            ->assertJsonCount(3, 'data.items');

        $this->fetch('/api/v1/client/wallet/transactions?per_page=0')
            ->assertOk()
            ->assertJsonPath('data.meta.per_page', 1);
    }
}
