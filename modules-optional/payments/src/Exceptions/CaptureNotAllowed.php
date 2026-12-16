<?php

declare(strict_types=1);

namespace Modules\Payments\Exceptions;

use App\Core\Exceptions\DomainException;

/** Capture or void asked for a payment that is not authorized (still pending, failed, or already settled the other way). */
final class CaptureNotAllowed extends DomainException
{
    public function __construct(string $status)
    {
        parent::__construct('PAYMENT_NOT_AUTHORIZED', __('Only an authorized payment can be captured or voided (this one is :status).', ['status' => $status]), 422);
    }
}
