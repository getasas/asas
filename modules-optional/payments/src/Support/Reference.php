<?php

declare(strict_types=1);

namespace Modules\Payments\Support;

use Modules\Payments\Exceptions\ReferenceTooLong;

/** Our own payment and refund references: one kit-wide limit, the same as the ledger's idempotency keys. */
final class Reference
{
    public const MAX = 191;

    /** @throws ReferenceTooLong */
    public static function assertValid(string $reference): void
    {
        if ($reference === '' || mb_strlen($reference) > self::MAX) {
            throw new ReferenceTooLong(self::MAX);
        }
    }
}
