<?php

declare(strict_types=1);

namespace Modules\Bookings\Exceptions;

use RuntimeException;

/** Refused at boot: the options cannot work together (online payment without the payments module). */
final class BookingsMisconfigured extends RuntimeException {}
