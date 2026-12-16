<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Testing;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Models\Media;
use Modules\Media\Services\FileUploadService;
use Modules\SupportTickets\Models\TicketCategory;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * For support-tickets tests in a TestCase with RefreshDatabase: call bootTickets() in setUp() and tearDownTickets()
 * in tearDown(). The clock is frozen on 2027-01-14 06:00 UTC; move it with `$this->later(days: 3)`.
 */
trait SupportTicketsHelpers
{
    protected function bootTickets(): void
    {
        CarbonImmutable::setTestNow('2027-01-14 06:00:00');
        Carbon::setTestNow('2027-01-14 06:00:00');
        $this->seed();
        Cache::flush();
        // The template pins the options in phpunit.xml; a test that needs another value sets it itself.
        config(['support-tickets.reopen_days' => '7', 'support-tickets.auto_close_days' => 7, 'support-tickets.open_limit' => 10, 'support-tickets.rate_limit_per_minute' => 100]);
    }

    protected function tearDownTickets(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
    }

    protected function later(int $days = 0, int $minutes = 1): void
    {
        $now = Carbon::now()->addDays($days)->addMinutes($minutes);
        CarbonImmutable::setTestNow($now->toImmutable());
        Carbon::setTestNow($now);
    }

    protected function api(string $method, string $path, ?User $as, array $data = [], array $headers = [])
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $as ? $this->withToken(JWTAuth::fromUser($as)) : $this->withoutToken();

        return $client->json($method, '/api/v1'.$path, $data, $headers);
    }

    protected function client(string $name = 'Client'): User
    {
        return User::query()->create([
            'full_name' => $name, 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'client', 'is_active' => true,
        ]);
    }

    protected function superAdmin(): User
    {
        return User::where('email', 'admin@info.com')->firstOrFail();
    }

    /** @param  list<string>  $routeNames */
    protected function staff(array $routeNames, string $name = 'Staff'): User
    {
        $role = Role::query()->create(['slug' => 'staff-'.uniqid(), 'is_active' => true]);
        $role->permissions()->attach(Permission::query()->whereIn('route_name', $routeNames)->pluck('id'));

        return User::query()->create([
            'full_name' => $name, 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'supervisor', 'is_active' => true, 'role_id' => $role->id,
        ]);
    }

    protected function categoryId(): int
    {
        return (int) TicketCategory::query()->orderBy('id')->value('id');
    }

    /** @param  array<string, mixed>  $extra */
    protected function openTicket(User $user, array $extra = [])
    {
        return $this->api('POST', '/client/support-tickets', $user, array_merge(
            ['subject' => 'I cannot pay', 'category_id' => $this->categoryId(), 'message' => 'The payment page fails.'],
            $extra,
        ));
    }

    protected function ticketId(User $user, array $extra = []): int
    {
        return (int) $this->openTicket($user, $extra)->assertCreated()->json('data.id');
    }

    /** A real upload through the Media module's own service, as this user: its `hash` goes in `attachments`. */
    protected function upload(User $user, string $name = 'receipt.pdf', string $mime = 'application/pdf'): Media
    {
        Storage::fake('public');

        return app(FileUploadService::class)->upload(null, UploadedFile::fake()->create($name, 20, $mime), 'support_upload', $user);
    }
}
