<?php

declare(strict_types=1);

namespace App\Infrastructure\Sms;

use App\Contracts\Sms\SmsDriver;

/**
 * Resolves the SMS driver named by config('sms.driver') (env SMS_DRIVER).
 *
 * Built-in: log, fake. Anything else must be listed in config('sms.drivers') with a `class`
 * implementing SmsDriver. In production, `log`/`fake`, an empty name and an unknown name all throw.
 */
class SmsManager
{
    private ?SmsDriver $resolved = null;

    private ?FakeSmsDriver $fake = null;

    public function driverName(): string
    {
        return $this->fake ? 'fake' : (string) config('sms.driver', '');
    }

    public function driver(): SmsDriver
    {
        return $this->fake ?? $this->resolved ??= $this->build($this->driverName());
    }

    /** Replace the driver with a recording one (tests). */
    public function fake(): FakeSmsDriver
    {
        return $this->fake = new FakeSmsDriver;
    }

    private function build(string $name): SmsDriver
    {
        if ($name === '') {
            throw new SmsDriverUnavailable('SMS_DRIVER is not set.');
        }

        if (in_array($name, ['log', 'fake'], true) && app()->isProduction()) {
            throw new SmsDriverUnavailable("The '{$name}' SMS driver cannot run in production. Set SMS_DRIVER to a real provider.");
        }

        if ($name === 'log') {
            return new LogSmsDriver;
        }

        if ($name === 'fake') {
            return $this->fake = new FakeSmsDriver;
        }

        $config = config("sms.drivers.{$name}");
        $class  = is_array($config) ? ($config['class'] ?? null) : null;

        if (! is_string($class) || ! is_a($class, SmsDriver::class, true)) {
            throw new SmsDriverUnavailable("Unknown SMS driver '{$name}': add it to config/sms.php drivers with a class implementing SmsDriver.");
        }

        return app()->make($class, ['config' => $config]);
    }
}
