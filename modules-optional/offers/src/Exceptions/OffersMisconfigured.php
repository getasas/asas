<?php

declare(strict_types=1);

namespace Modules\Offers\Exceptions;

use RuntimeException;

/** An install option with a value that cannot work: the app refuses to boot. */
final class OffersMisconfigured extends RuntimeException {}
