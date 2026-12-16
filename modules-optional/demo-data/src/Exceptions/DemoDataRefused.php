<?php

declare(strict_types=1);

namespace Modules\DemoData\Exceptions;

use RuntimeException;

/** Seeding outside local or testing, or a purge that a real row blocks. The message says what to do. */
final class DemoDataRefused extends RuntimeException {}
