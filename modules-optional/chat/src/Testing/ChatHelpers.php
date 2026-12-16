<?php

declare(strict_types=1);

namespace Modules\Chat\Testing;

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
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * For chat tests in a TestCase with RefreshDatabase: call bootChat() in setUp() and tearDownChat() in tearDown().
 * The clock is frozen on 2026-12-14 06:00 UTC; move it with `Carbon::setTestNow(...)`.
 */
trait ChatHelpers
{
    protected function bootChat(): void
    {
        // Before the first read of the test transaction (MySQL error 1412 otherwise, on the first test of a run).
        ChatTestRecord::ensureTable();
        CarbonImmutable::setTestNow('2026-12-14 06:00:00');
        Carbon::setTestNow('2026-12-14 06:00:00');
        $this->requiresAdmin();
        $this->seed();
        Cache::flush();
        // The template pins the options in phpunit.xml; a test that needs another value sets it itself.
        config(['chat.notify' => 'private', 'chat.edit_window_minutes' => 15, 'chat.close_after_hours' => 72, 'chat.attachments' => 'on', 'chat.rate_limit_per_minute' => 30]);
    }

    protected function tearDownChat(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
    }

    protected function api(string $method, string $path, ?User $as, array $data = [])
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $as ? $this->withToken(JWTAuth::fromUser($as)) : $this->withoutToken();

        return $client->json($method, '/api/v1'.$path, $data);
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
    protected function staff(array $routeNames): User
    {
        $role = Role::query()->create(['slug' => 'staff-'.uniqid(), 'is_active' => true]);
        $role->permissions()->attach(Permission::query()->whereIn('route_name', $routeNames)->pluck('id'));

        return User::query()->create([
            'full_name' => 'Staff', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'supervisor', 'is_active' => true, 'role_id' => $role->id,
        ]);
    }

    /** A real upload through the Media module's own service, as this user: returns the Media row (its `hash` goes in `attachments`). */
    protected function upload(User $user, string $name = 'invoice.pdf', string $mime = 'application/pdf'): Media
    {
        Storage::fake('public');

        return app(FileUploadService::class)->upload(null, UploadedFile::fake()->create($name, 20, $mime), 'chat_upload', $user);
    }

    protected function messagesUrl(string $type, int $id): string
    {
        return "/client/chat/{$type}/{$id}/messages";
    }
}
