<?php

declare(strict_types=1);

namespace Modules\Exports\Exceptions;

use RuntimeException;

/** An option value that cannot work, refused at boot. */
final class ExportsMisconfigured extends RuntimeException {}
