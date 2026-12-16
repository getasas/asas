<?php

declare(strict_types=1);

namespace Modules\Commission\Events;

use Modules\Commission\Models\CommissionDocument;

/** A tax invoice or credit note was issued and committed. Dispatched after the transaction. */
final class CommissionDocumentIssued
{
    public function __construct(public readonly CommissionDocument $document) {}
}
