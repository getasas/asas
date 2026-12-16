<?php

declare(strict_types=1);

namespace App\Contracts\Push;

use App\Infrastructure\Push\PushMessage;
use App\Infrastructure\Push\PushResult;

/**
 * One push provider. Add one by implementing this and handling it in PushManager.
 */
interface PushDriver
{
    /**
     * Send one message to one device token. Return a PushResult for anything the provider answered;
     * throw PushDriverUnavailable for a broken setup (credentials) and let transport errors bubble up.
     */
    public function send(string $token, PushMessage $message, bool $validateOnly = false): PushResult;
}
