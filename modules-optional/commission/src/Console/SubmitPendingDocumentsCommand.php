<?php

declare(strict_types=1);

namespace Modules\Commission\Console;

use Illuminate\Console\Command;
use Modules\Commission\Listeners\SubmitToAuthority;
use Modules\Commission\Models\CommissionDocument;

/** Tries again the documents the tax authority seam has not accepted yet. Does nothing with the default (no authority). */
class SubmitPendingDocumentsCommand extends Command
{
    protected $signature = 'commission:submit-pending';

    protected $description = 'Send the commission documents the tax authority has not accepted yet';

    public function handle(SubmitToAuthority $submitter): int
    {
        $done = 0;

        CommissionDocument::query()->whereNull('authority_submitted_at')->orderBy('id')->each(function (CommissionDocument $document) use ($submitter, &$done): void {
            if ($submitter->submit($document)) {
                $done++;
            }
        });

        $this->info("{$done} document(s) submitted.");

        return self::SUCCESS;
    }
}
