<?php

namespace App\Console\Commands;

use App\Infrastructure\Push\Drivers\FcmPushDriver;
use App\Infrastructure\Push\PushManager;
use App\Infrastructure\Push\PushMessage;
use Illuminate\Console\Command;
use Modules\Devices\Models\Device;
use Throwable;

class PushCheckCommand extends Command
{
    protected $signature = 'push:check {token? : A real device token to validate a message against (nothing is delivered)}';

    protected $description = 'Check the push setup with the real credentials: get an access token and, with a token, validate one message without sending it';

    public function handle(PushManager $push): int
    {
        if (! $push->enabled()) {
            $this->error('NOTIFICATIONS_PUSH is none: set it to fcm first.');

            return self::FAILURE;
        }

        $devicesMissing = ! class_exists(Device::class);

        if ($devicesMissing) {
            $this->error('The devices module is not installed: there are no device tokens to send to. Add it with asas add devices.');
        }

        try {
            $driver = $push->driver();

            if ($driver instanceof FcmPushDriver) {
                $driver->accessToken();
                $this->info('Service account accepted: an access token was issued.');
            }

            $token = $this->argument('token');

            if ($token !== null) {
                $result = $driver->send((string) $token, new PushMessage('Check', 'Push check'), validateOnly: true);

                if (! $result->ok) {
                    $this->error('Validation failed: '.$result->error);

                    return self::FAILURE;
                }

                $this->info('The message was validated by the provider (not delivered).');
            }
        } catch (Throwable $e) {
            $this->error('Push check failed: '.$e->getMessage());

            return self::FAILURE;
        }

        return $devicesMissing ? self::FAILURE : self::SUCCESS;
    }
}
