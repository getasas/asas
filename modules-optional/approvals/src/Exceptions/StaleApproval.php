<?php

declare(strict_types=1);

namespace Modules\Approvals\Exceptions;

use App\Core\Exceptions\DomainException;

/**
 * The live record changed after the request was submitted, so approving would overwrite a newer value
 * the reviewer never saw. Nothing changed; reject the request and let the owner propose again.
 */
final class StaleApproval extends DomainException
{
    /** @param  list<string>  $fields */
    public function __construct(array $fields)
    {
        parent::__construct('APPROVAL_STALE', __('The record changed after this request was made.'), 409, ['fields' => $fields]);
    }
}
