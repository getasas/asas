<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    public function test_core_commands_are_scheduled_safely(): void
    {
        Artisan::all();
        $events = collect(app(Schedule::class)->events());

        foreach (['media:clean-orphaned'] as $command) {
            $event = $events->first(fn ($e) => str_contains($e->command, $command));

            $this->assertNotNull($event, "{$command} is not scheduled");
            $this->assertTrue($event->onOneServer, "{$command} must run on one server");
            $this->assertTrue($event->withoutOverlapping, "{$command} must not overlap");
        }
    }

    public function test_optional_module_commands_are_scheduled_only_when_registered(): void
    {
        $registered = array_keys(Artisan::all());

        foreach (['devices:prune', 'audit:prune'] as $command) {
            $scheduled = collect(app(Schedule::class)->events())->contains(fn ($e) => str_contains($e->command, $command));

            $this->assertSame(in_array($command, $registered, true), $scheduled, $command);
        }
    }

    public function test_schedule_list_runs(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('media:clean-orphaned')->assertSuccessful();
    }
}
