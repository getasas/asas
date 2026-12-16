<?php

declare(strict_types=1);

namespace Modules\Commission\Contracts;

use Modules\Commission\Models\CommissionDocument;

/**
 * The seam for a tax authority (ZATCA phase 2): a later module binds its own implementation. The default does
 * nothing (`enabled()` is false, so nothing is called and nothing is retried). Called after the document is
 * committed; a returned array is stored on the document (`authority`), and the document is marked submitted.
 * A thrown error leaves the document pending, and `commission:submit-pending` tries it again.
 */
interface InvoiceAuthority
{
    public function enabled(): bool;

    /** @return array<string, mixed>|null what to store with the document (uuid, hash, QR...), or null */
    public function submit(CommissionDocument $document): ?array;
}
