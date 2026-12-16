<?php

declare(strict_types=1);

namespace App\Infrastructure\Sms;

use RuntimeException;

/** The provider was throttling or down (HTTP 429/5xx): the same message may succeed later, so a queued job can retry. */
class SmsTemporaryFailure extends RuntimeException {}
