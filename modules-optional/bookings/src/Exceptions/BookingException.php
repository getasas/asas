<?php

declare(strict_types=1);

namespace Modules\Bookings\Exceptions;

use App\Core\Exceptions\DomainException;
use Modules\Bookings\Enums\BookingStatus;

/** Every refusal of the bookings module: a machine code, a message and the HTTP status. */
final class BookingException extends DomainException
{
    public static function illegalMove(BookingStatus $from, BookingStatus $to): self
    {
        return new self('BOOKING_ILLEGAL_TRANSITION', __('A booking that is :from cannot become :to.', ['from' => $from->label(), 'to' => $to->label()]), 409, ['from' => $from->value, 'to' => $to->value]);
    }

    public static function slotUnavailable(): self
    {
        return new self('BOOKING_SLOT_UNAVAILABLE', __('This time is not available. Pick another one.'), 409);
    }

    public static function cancelWindowClosed(int $hours): self
    {
        return new self('BOOKING_CANCEL_WINDOW_CLOSED', __('A booking can be cancelled up to :hours hours before it starts. Contact the provider.', ['hours' => $hours]), 403);
    }

    public static function tooEarly(?string $message = null): self
    {
        return new self('BOOKING_TOO_EARLY', $message ?? __('This can only be done after the booking start time.'), 422);
    }

    /** A pricing module (offers) could not keep what it quoted a moment ago: the customer asks again and is priced again. */
    public static function priceChanged(): self
    {
        return new self('BOOKING_PRICE_CHANGED', __('The price changed while you were booking. Please try again.'), 409);
    }

    public static function codeNotAccepted(): self
    {
        return new self('BOOKING_CODE_NOT_ACCEPTED', __('Discount codes are not accepted.'), 422);
    }

    public static function codeNotUsable(): self
    {
        return new self('BOOKING_CODE_NOT_USABLE', __('This code cannot be used for this booking.'), 422);
    }

    public static function invalid(string $code, string $message): self
    {
        return new self($code, $message, 422);
    }

    public static function paymentUnavailable(string $message): self
    {
        return new self('BOOKING_PAYMENT_UNAVAILABLE', $message, 502);
    }

    public static function accountHasBookings(): self
    {
        return new self('BOOKING_ACCOUNT_HAS_BOOKINGS', __('You have bookings that are not finished. Cancel them first, then delete your account.'), 409);
    }
}
