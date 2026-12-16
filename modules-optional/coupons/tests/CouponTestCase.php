<?php

declare(strict_types=1);

namespace Modules\Coupons\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Coupons\Testing\CouponsHelpers;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/** Users, API calls and the module's default options, for the tests that need no other module. */
abstract class CouponTestCase extends TestCase
{
    use CouponsHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        $this->seed();
        config(['coupons.funded_by' => 'platform', 'coupons.stacking' => 'off']);
    }

    protected function api(string $method, string $path, ?User $as, array $data = [], array $headers = [])
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $as ? $this->withToken(JWTAuth::fromUser($as)) : $this->withoutToken();

        return $client->json($method, '/api/v1'.$path, $data, $headers);
    }

    protected function client(): User
    {
        return User::query()->create([
            'full_name' => 'Client', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'client', 'is_active' => true,
        ]);
    }

    protected function superAdmin(): User
    {
        return User::where('email', 'admin@info.com')->firstOrFail();
    }
}
