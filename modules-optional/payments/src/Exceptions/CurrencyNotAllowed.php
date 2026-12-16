<?php

declare(strict_types=1);

namespace Modules\Payments\Exceptions;

use App\Core\Exceptions\DomainException;

/** A payment in a currency that is not the project's (config project.currency). The currency is never the client's choice. */
final class CurrencyNotAllowed extends DomainException
{
    public function __construct(string $given, string $project)
    {
        parent::__construct('PAYMENT_CURRENCY_INVALID', __('Payments are in :currency only.', ['currency' => $project]), 422, ['given' => $given, 'project' => $project]);
    }
}
