<?php

declare(strict_types=1);

namespace Modules\Consent\Exceptions;

use RuntimeException;

/** An option value that cannot work: refused at boot, with the reason. */
final class ConsentMisconfigured extends RuntimeException {}
