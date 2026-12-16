<?php

declare(strict_types=1);

namespace Modules\Payments\Exceptions;

use App\Core\Exceptions\DomainException;

final class NotSupported extends DomainException
{
    public function __construct(?string $what = null)
    {
        parent::__construct('PAYMENT_NOT_SUPPORTED', __(':what is not supported by this payment gateway.', ['what' => $what ?? __('This operation')]), 501);
    }
}
