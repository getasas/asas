<?php

declare(strict_types=1);

namespace Modules\Bookings\Contracts;

/** A discount on one service line: minor units before VAT, and a short reference saved on the booking item ("offer:12"). */
final readonly class ServiceDiscount
{
    public function __construct(public int $minor, public string $ref) {}
}
