<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class UserSearchEscapeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        $this->seed();
    }

    private function search(string $term): array
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());

        return $this->withToken($token)
            ->getJson('/api/v1/admin/users?search='.urlencode($term))
            ->assertOk()
            ->json('data.data');
    }

    public function test_percent_and_underscore_are_matched_as_typed(): void
    {
        $this->assertCount(0, $this->search('%'));
        $this->assertCount(0, $this->search('_'));

        User::query()->where('email', 'client@info.com')->update(['full_name' => '50% a_b Client']);

        $this->assertCount(1, $this->search('50%'));
        $this->assertCount(1, $this->search('a_b'));
        $this->assertCount(0, $this->search('a_c'));
    }
}
