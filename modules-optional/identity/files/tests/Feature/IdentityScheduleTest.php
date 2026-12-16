<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class IdentityScheduleTest extends TestCase
{
    public function test_identity_commands_are_scheduled_safely(): void
    {
        Artisan::all();
        $events = collect(app(Schedule::class)->events());

        foreach (['users:purge-deleted', 'sms:prune'] as $command) {
            $event = $events->first(fn ($e) => str_contains($e->command, $command));

            $this->assertNotNull($event, "{$command} is not scheduled");
            $this->assertTrue($event->onOneServer, "{$command} must run on one server");
            $this->assertTrue($event->withoutOverlapping, "{$command} must not overlap");
        }
    }

    public function test_schedule_list_shows_the_purge_command(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('users:purge-deleted')->assertSuccessful();
    }
}
