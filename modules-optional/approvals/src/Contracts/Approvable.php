<?php

declare(strict_types=1);

namespace Modules\Approvals\Contracts;

/**
 * A model whose changes wait for approval. Implement it on the model (with the RequiresApproval trait
 * for the usual behaviour) and give the model a morph alias in its module's provider.
 */
interface Approvable
{
    /** @return list<string> the attributes a request may propose; anything else is refused */
    public function approvableFields(): array;

    /**
     * Writes approved values to the live record. Called inside the approval's transaction.
     *
     * @param  array<string, mixed>  $values
     */
    public function applyApproved(array $values): void;
}
