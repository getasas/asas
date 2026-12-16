<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Models\Permission;
use App\Models\User;
use App\Support\Auth\PermissionSync;
use Illuminate\Support\Facades\Artisan;
use Modules\Payments\Models\Payment;

require_once __DIR__.'/PaymentsTestCase.php';

final class PaymentEndpointsTest extends PaymentsTestCase
{
    private function create(array $body, ?string $key = 'pay-key-0001')
    {
        return $this->actingAsUser($this->user)->postJson('/api/v1/client/payments', $body, $key ? ['Idempotency-Key' => $key] : []);
    }

    public function test_routes_are_registered_for_permission_sync(): void
    {
        $this->requiresAdmin();

        $names = PermissionSync::routeNames();

        $this->assertContains('admin.payments.index', $names);
        $this->assertNotContains('webhooks.payments', $names); // public, signature-verified, not a permission

        Artisan::call('permissions:sync');
        $this->assertTrue(Permission::query()->where('route_name', 'admin.payments.index')->exists());
    }

    public function test_guest_gets_401_and_the_key_is_required(): void
    {
        $this->postJson('/api/v1/client/payments', ['amount' => 1000], ['Idempotency-Key' => 'pay-key-0001'])->assertUnauthorized();
        $this->create(['amount' => 1000], key: null)->assertStatus(422);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_create_returns_201_with_the_stub_redirect_and_stores_integer_minor_units(): void
    {
        $this->create(['amount_major' => '12.50', 'description' => 'Top up'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.amount', 1250)
            ->assertJsonPath('data.amount_major', '12.50')
            ->assertJsonPath('data.currency', 'SAR')
            ->assertJsonPath('data.driver', 'stub');

        $payment = Payment::query()->firstOrFail();
        $this->assertSame(1250, $payment->amount);
        $this->assertSame('u'.$this->user->getKey().':pay-key-0001', $payment->reference);
        $this->assertSame($this->user->getKey(), $payment->user_id);
        $this->assertNull($payment->payable_type);
    }

    public function test_replay_with_the_same_key_creates_one_payment(): void
    {
        $first  = $this->create(['amount' => 1000])->assertCreated();
        $second = $this->create(['amount' => 1000])->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_validation(): void
    {
        $this->create(['amount' => 1])->assertStatus(422);                       // below min_amount
        $this->create(['amount' => 1000, 'amount_major' => '10.00'], 'pay-key-0002')->assertStatus(422); // both given
        $this->create(['amount_major' => '1.234'], 'pay-key-0003')->assertStatus(422); // too many decimals for SAR
        $this->create([], 'pay-key-0004')->assertStatus(422);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_client_cannot_choose_the_return_url_or_status(): void
    {
        $this->create(['amount' => 1000, 'return_url' => 'https://evil.test', 'status' => 'paid', 'driver' => 'moyasar'])->assertCreated();

        $payment = Payment::query()->firstOrFail();
        $this->assertSame('pending', $payment->status->value);
        $this->assertSame('stub', $payment->driver);
        $this->assertStringStartsWith('https://app.example.test/return', $payment->redirect_url);
    }

    public function test_show_is_owner_only(): void
    {
        $mine   = $this->makePayment('stub', 'gw_mine');
        $other  = User::query()->create(['full_name' => 'Other', 'email' => 'other@example.test', 'is_active' => true, 'user_type' => 'client']);
        $theirs = $this->makePayment('stub', 'gw_theirs');
        $theirs->forceFill(['user_id' => $other->getKey()])->save();

        $this->actingAsUser($this->user)->getJson("/api/v1/client/payments/{$mine->getKey()}")->assertOk()->assertJsonPath('data.id', $mine->getKey());
        $this->actingAsUser($this->user)->getJson("/api/v1/client/payments/{$theirs->getKey()}")->assertNotFound();
    }

    public function test_show_needs_a_login(): void
    {
        $this->getJson('/api/v1/client/payments/'.$this->makePayment()->getKey())->assertUnauthorized();
    }

    public function test_admin_list_needs_permission_and_filters(): void
    {
        $this->requiresAdmin();

        $this->makePayment('stub', 'gw_a');
        $this->makePayment('moyasar', 'gw_b', status: 'paid');

        $this->actingAsType('supervisor')->getJson('/api/v1/admin/payments')->assertForbidden();

        $this->actingAsType('super_admin')->getJson('/api/v1/admin/payments?status=paid')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.driver', 'moyasar')
            ->assertJsonPath('data.items.0.gateway_reference', 'gw_b');

        $this->actingAsType('super_admin')->getJson('/api/v1/admin/payments')->assertOk()->assertJsonPath('data.meta.total', 2);
    }
}
