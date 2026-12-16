<?php

declare(strict_types=1);

namespace Modules\Reviews\Exceptions;

use RuntimeException;

/** An option value that cannot work, refused at boot. */
final class ReviewsMisconfigured extends RuntimeException {}
