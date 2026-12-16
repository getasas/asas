<?php

declare(strict_types=1);

namespace Modules\Providers\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Providers\Models\ProviderInvite;

/**
 * An invitation was issued. $token is the only time the plain token exists outside the owner's response:
 * a project that wants to deliver it by SMS or email listens here. Do not log or store it.
 */
final class ProviderInviteCreated implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly ProviderInvite $invite, public readonly string $token) {}
}
