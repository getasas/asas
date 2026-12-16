<?php

declare(strict_types=1);

namespace Modules\Commission\Support;

use Modules\Commission\Contracts\InvoiceAuthority;
use Modules\Commission\Models\CommissionDocument;

/** The default seam: no authority, nothing to do. */
final class NullInvoiceAuthority implements InvoiceAuthority
{
    public function enabled(): bool
    {
        return false;
    }

    public function submit(CommissionDocument $document): ?array
    {
        return null;
    }
}
