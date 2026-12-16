<?php

declare(strict_types=1);

namespace Modules\Commission\Listeners;

use Modules\Commission\Contracts\InvoiceAuthority;
use Modules\Commission\Events\CommissionDocumentIssued;
use Modules\Commission\Models\CommissionDocument;
use Throwable;

/** Hands an issued document to the tax authority seam, when one is bound. A failure leaves it pending for the retry command. */
class SubmitToAuthority
{
    public function __construct(private readonly InvoiceAuthority $authority) {}

    public function handle(CommissionDocumentIssued $event): void
    {
        $this->submit($event->document);
    }

    public function submit(CommissionDocument $document): bool
    {
        if (! $this->authority->enabled() || $document->authority_submitted_at !== null) {
            return false;
        }

        try {
            $returned = $this->authority->submit($document);
            $document->forceFill(['authority' => $returned, 'authority_submitted_at' => now()])->save();

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
