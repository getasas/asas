<?php

declare(strict_types=1);

namespace Modules\Ledger;

/**
 * The platform as a ledger owner (its commission, VAT payable, receivable from the gateway...).
 * Stored as owner_type `platform`, owner_id 0. Not a database row.
 */
final class Platform
{
    public const TYPE = 'platform';

    public const ID = 0;
}
