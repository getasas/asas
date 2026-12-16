<?php

declare(strict_types=1);

namespace Modules\Payments\Exceptions;

use App\Core\Exceptions\DomainException;

/** The gateway refused, timed out or answered something we cannot use. The detail goes to context, not to the client. */
final class GatewayError extends DomainException
{
    /** @param  int|null  $gatewayStatus  the gateway's HTTP status; null when no answer arrived (timeout, connection) */
    public function __construct(string $driver, string $detail = '', public readonly ?int $gatewayStatus = null)
    {
        parent::__construct('PAYMENT_GATEWAY_ERROR', __('The payment gateway is unavailable. Please try again.'), 502, ['driver' => $driver, 'detail' => $detail]);
    }

    /**
     * True when we cannot know whether the gateway acted: no answer, or a 5xx. A refund or capture in doubt
     * must be checked at the gateway before it is retried. A 4xx is a clear refusal: nothing happened.
     */
    public function inDoubt(): bool
    {
        return $this->gatewayStatus === null || $this->gatewayStatus >= 500;
    }
}
