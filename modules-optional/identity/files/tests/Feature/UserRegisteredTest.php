<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserType;
use App\Events\UserRegistered;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Identity announces a new account (the notifications listener is tested in NotificationsListenerTest).
 */
final class UserRegisteredTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_user_announces_it(): void
    {
        Event::fake([UserRegistered::class]);

        $user = User::query()->create([
            'full_name' => 'New Client',
            'email'     => 'new-client@example.test',
            'phone'     => '500000099',
            'password'  => 'secret-password',
            'user_type' => UserType::CLIENT->value,
        ]);

        Event::assertDispatched(UserRegistered::class, fn (UserRegistered $e) => $e->user->is($user));
    }
}
