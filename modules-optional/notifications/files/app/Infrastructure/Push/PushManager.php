<?php

declare(strict_types=1);

namespace App\Infrastructure\Push;

use App\Contracts\Push\PushDriver;
use App\Infrastructure\Push\Drivers\FcmPushDriver;
use Illuminate\Container\Attributes\Singleton;

/**
 * Resolves the push driver named by config('push.driver') (env NOTIFICATIONS_PUSH): none | fcm | fake.
 * One instance per app, so a fake set in a test is the one the job uses.
 */
#[Singleton]
class PushManager
{
    private ?PushDriver $resolved = null;

    private ?FakePushDriver $fake = null;

    public function driverName(): string
    {
        return $this->fake ? 'fake' : (string) config('push.driver', 'none');
    }

    /** True when push delivery is on, so channels and jobs know whether to do anything. */
    public function enabled(): bool
    {
        return $this->driverName() !== 'none';
    }

    public function driver(): PushDriver
    {
        return $this->fake ?? $this->resolved ??= $this->build($this->driverName());
    }

    /** Replace the driver with a recording one (tests). */
    public function fake(): FakePushDriver
    {
        return $this->fake = new FakePushDriver;
    }

    private function build(string $name): PushDriver
    {
        return match ($name) {
            'fcm'   => new FcmPushDriver((array) config('push.fcm')),
            'fake'  => $this->fake = new FakePushDriver,
            default => throw new PushDriverUnavailable("Push driver '{$name}' is not available: set NOTIFICATIONS_PUSH to fcm."),
        };
    }
}
