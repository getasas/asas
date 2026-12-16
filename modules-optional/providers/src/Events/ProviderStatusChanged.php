<?php

declare(strict_types=1);

namespace Modules\Providers\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Providers\Models\Provider;

/** A provider's status changed (approved, suspended, reactivated, closed). Other modules stop or resume its work here. */
final class ProviderStatusChanged implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Provider $provider, public readonly string $from, public readonly string $to) {}
}
