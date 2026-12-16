<?php

declare(strict_types=1);

namespace Modules\Payments\Exceptions;

use App\Core\Exceptions\DomainException;

final class InvalidWebhookSignature extends DomainException
{
    public function __construct()
    {
        parent::__construct('PAYMENT_WEBHOOK_INVALID', __('Invalid webhook signature.'), 400);
    }
}
