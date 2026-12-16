<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Exceptions;

use App\Core\Exceptions\DomainException;
use Modules\Subscriptions\Enums\SubscriptionStatus;

/** Every refusal of the subscriptions module: a machine code, a message and the HTTP status. */
final class SubscriptionException extends DomainException
{
    public static function illegalMove(SubscriptionStatus $from, SubscriptionStatus $to): self
    {
        return new self('SUBSCRIPTION_ILLEGAL_TRANSITION', __('A subscription that is :from cannot become :to.', ['from' => $from->label(), 'to' => $to->label()]), 409, ['from' => $from->value, 'to' => $to->value]);
    }

    public static function cannotChangePlan(SubscriptionStatus $status): self
    {
        return new self('SUBSCRIPTION_CANNOT_CHANGE_PLAN', __('The plan of a subscription that is :status cannot be changed.', ['status' => $status->label()]), 409, ['status' => $status->value]);
    }

    public static function alreadySubscribed(): self
    {
        return new self('SUBSCRIPTION_ALREADY_EXISTS', __('There is already a subscription. Cancel it or change its plan.'), 409);
    }

    public static function planUnavailable(): self
    {
        return new self('SUBSCRIPTION_PLAN_UNAVAILABLE', __('This plan is not available.'), 422);
    }

    public static function notAllowed(string $message): self
    {
        return new self('SUBSCRIPTION_SUBSCRIBER_NOT_ALLOWED', $message, 403);
    }

    public static function paymentUnavailable(string $message): self
    {
        return new self('SUBSCRIPTION_PAYMENT_UNAVAILABLE', $message, 502);
    }

    public static function needsCard(): self
    {
        return new self('SUBSCRIPTION_NEEDS_CARD', __('Automatic renewal needs the customer to save the card and agree to be charged later.'), 422);
    }

    public static function codeNotAccepted(): self
    {
        return new self('SUBSCRIPTION_CODE_NOT_ACCEPTED', __('Discount codes are not accepted.'), 422);
    }

    public static function codeOnTrial(): self
    {
        return new self('SUBSCRIPTION_CODE_ON_TRIAL', __('A code cannot be used with a free trial. Use it when you pay.'), 422);
    }

    public static function paymentOpen(): self
    {
        return new self('SUBSCRIPTION_PAYMENT_OPEN', __('A payment is already open for this period, so a code cannot be added to it.'), 409);
    }

    public static function invalid(string $code, string $message): self
    {
        return new self($code, $message, 422);
    }
}
