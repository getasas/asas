<?php

declare(strict_types=1);

namespace Modules\Payments\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Payments\Models\PaymentEvent;
use Modules\Payments\Support\PayloadScrubber;
use Modules\Payments\Support\WebhookEvent;
use Throwable;

/**
 * The lifecycle of one inbound webhook event, unique per (driver, event_id):
 *
 *     received -> processing -> processed
 *                     |
 *                     v
 *                   failed -> (next delivery) processing -> ...
 *
 * A delivery claims the row with ONE atomic UPDATE: of two deliveries racing on it, exactly one wins.
 * A row left `processing` longer than `payments.webhook_stale_seconds` belongs to a worker that died and may be
 * claimed again. Only the claim columns change; the payload is written once, stripped, by the first delivery.
 * Written with the query builder: the PaymentEvent model stays append-only.
 */
class WebhookInbox
{
    public const RECEIVED = 'received';

    public const PROCESSING = 'processing';

    public const PROCESSED = 'processed';

    public const FAILED = 'failed';

    /** Store the event if it is new, then claim it. True when this delivery may run it. */
    public function claim(string $driver, WebhookEvent $event, ?int $paymentId): bool
    {
        try {
            PaymentEvent::query()->forceCreate([
                'driver'     => $driver,
                'event_id'   => $event->eventId,
                'payment_id' => $paymentId,
                'type'       => $event->type,
                'payload'    => PayloadScrubber::strip($event->payload), // never the webhook secret or personal data
                'status'     => self::RECEIVED,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // a redelivery of a stored event: claim it below if it is not done or running
        }

        $stale = now()->subSeconds((int) config('payments.webhook_stale_seconds', 300));

        return DB::table('payment_events')
            ->where('driver', $driver)
            ->where('event_id', $event->eventId)
            ->where(fn ($q) => $q
                ->whereIn('status', [self::RECEIVED, self::FAILED])
                ->orWhere(fn ($q) => $q->where('status', self::PROCESSING)->where('updated_at', '<', $stale)))
            ->update(['status' => self::PROCESSING, 'updated_at' => now()]) === 1;
    }

    public function isProcessed(string $driver, string $eventId): bool
    {
        return DB::table('payment_events')->where('driver', $driver)->where('event_id', $eventId)->where('status', self::PROCESSED)->exists();
    }

    public function processed(string $driver, string $eventId): void
    {
        $this->mark($driver, $eventId, self::PROCESSED, null);
    }

    /** Left re-runnable: the gateway's next delivery of this event claims it again. */
    public function failed(string $driver, string $eventId, Throwable|string $why): void
    {
        $this->mark($driver, $eventId, self::FAILED, $why instanceof Throwable ? class_basename($why).': '.$why->getMessage() : $why);
    }

    private function mark(string $driver, string $eventId, string $status, ?string $error): void
    {
        DB::table('payment_events')->where('driver', $driver)->where('event_id', $eventId)->update([
            'status'     => $status,
            'error'      => $error === null ? null : mb_substr($error, 0, 500),
            'updated_at' => now(),
        ]);
    }
}
