<?php

declare(strict_types=1);

namespace Modules\Bookings\Contracts;

/** What a code gives on a booking. */
final readonly class CodeDiscount
{
    /**
     * @param  array<int, int>  $lines  service id => minor units off that line, before VAT
     * @param  string  $ref  kept on the booking items (for example "coupon:12")
     * @param  bool  $platformFunded  the platform pays: with split payments the provider's share stays what it was
     *                                without the code, so the discount comes out of the platform's part
     */
    public function __construct(
        public array $lines,
        public string $ref,
        public bool $platformFunded = false,
    ) {}
}
