<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Infrastructure\Push\PushDriverUnavailable;
use App\Infrastructure\Push\PushManager;
use App\Infrastructure\Push\PushMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Devices\Models\Device;
use RuntimeException;

/**
 * Sends one push message to one device. One job per token, so one bad token never blocks the others.
 *
 * Retries throttling and provider outages with backoff. Deletes the device only when the provider says the
 * token is unregistered. A broken setup (credentials) fails the job without retrying.
 */
class SendPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @param array<string, scalar|null> $data */
    public function __construct(
        public readonly int $deviceId,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
    ) {
        $this->afterCommit();
        $this->onQueue(config('notify.queue', 'notifications'));
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(PushManager $push): void
    {
        $device = Device::query()->find($this->deviceId);

        if (! $device) {
            return;
        }

        try {
            $result = $push->driver()->send((string) $device->token, new PushMessage($this->title, $this->body, $this->data));
        } catch (PushDriverUnavailable $e) {
            Log::error('Push not sent: '.$e->getMessage());
            $this->fail($e);

            return;
        }

        if ($result->ok) {
            return;
        }

        if ($result->invalidToken) {
            $device->delete();

            return;
        }

        if ($result->retryable) {
            throw new RuntimeException((string) $result->error);
        }

        Log::warning('Push refused', ['device_id' => $this->deviceId, 'error' => $result->error]);
    }
}
