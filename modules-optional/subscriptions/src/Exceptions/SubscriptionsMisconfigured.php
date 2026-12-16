<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Exceptions;

use RuntimeException;

/** The app refuses to boot with an option that cannot work (the reason is the message). */
final class SubscriptionsMisconfigured extends RuntimeException {}
