<?php

declare(strict_types=1);

namespace Modules\Chat\Links;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Models\Booking;
use Modules\Chat\Chat;
use Modules\Chat\Contracts\ChatRecord;
use Modules\Providers\Models\ProviderMember;

/**
 * chat + bookings link: a booking is a chat record. Copied in only when both modules are installed (at install or
 * later, whichever comes second); the chat provider calls register() when this class exists.
 *
 * Participants: the customer (`customer`) and every current member of the booking's provider (`provider`). A booking
 * still `awaiting_payment` has no chat yet. The thread closes `close-after-hours` after the booking is completed,
 * cancelled, rejected or marked no-show.
 */
final class BookingLink implements ChatRecord
{
    public static function register(): void
    {
        Chat::register('booking', self::class);
    }

    public function find(int $id): ?Model
    {
        return Booking::query()->find($id);
    }

    /** @return array<int, string> */
    public function participants(Model $record): array
    {
        /** @var Booking $record */
        if ($record->status === BookingStatus::AwaitingPayment) {
            return [];
        }

        $people = [];

        foreach (ProviderMember::query()->where('provider_id', $record->provider_id)->pluck('user_id') as $userId) {
            $people[(int) $userId] = 'provider';
        }

        // The customer is last: a person who is both (books at their own provider) is the customer in this booking.
        $people[(int) $record->customer_id] = 'customer';

        return $people;
    }

    public function recordsFor(int $userId): Builder
    {
        return Booking::query()
            ->where('status', '<>', BookingStatus::AwaitingPayment->value)
            ->where(fn (Builder $q) => $q->where('customer_id', $userId)
                ->orWhereIn('provider_id', ProviderMember::query()->where('user_id', $userId)->select('provider_id')));
    }

    public function closedAt(Model $record): ?CarbonInterface
    {
        /** @var Booking $record */
        return match ($record->status) {
            BookingStatus::Completed                       => $record->completed_at ?? $record->updated_at,
            BookingStatus::Cancelled                       => $record->cancelled_at ?? $record->updated_at,
            BookingStatus::Rejected, BookingStatus::NoShow => $record->updated_at,
            default                                        => null,
        };
    }

    public function label(Model $record): string
    {
        return __('Booking #:id', ['id' => $record->getKey()]);
    }
}
