<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Modules\Providers\Models\Provider;
use Modules\Providers\Models\ProviderMember;
use Modules\Subscriptions\Exceptions\SubscriptionException;

/** Who may subscribe (option `subscribers`) and which model a request subscribes. */
final class Subscribers
{
    public static function providersInstalled(): bool
    {
        return class_exists(Provider::class);
    }

    /** @return 'users'|'providers'|'both' */
    public static function mode(): string
    {
        $mode = (string) config('subscriptions.subscribers', 'auto');

        return $mode === 'auto' ? (self::providersInstalled() ? 'providers' : 'users') : $mode;
    }

    /**
     * The subscriber of a request. `kind` is `user` or `provider`; with a single allowed kind it may be left out. A
     * provider subscribes through its owner (the payer), and only while the provider is active.
     */
    public static function resolve(User $user, ?string $kind, ?int $providerId): Model
    {
        $mode = self::mode();
        $kind ??= $mode === 'users' ? 'user' : ($mode === 'providers' ? 'provider' : null);

        if ($kind === 'user' && $mode !== 'providers') {
            return $user;
        }

        if ($kind === 'provider' && $mode !== 'users' && self::providersInstalled()) {
            $provider = $providerId === null ? null : Provider::query()->find($providerId);
            $owner    = $provider !== null && ProviderMember::query()->where('provider_id', $provider->getKey())->where('user_id', $user->getKey())->where('role', ProviderMember::OWNER)->exists();

            if (! $owner || ! $provider->isActive()) {
                throw SubscriptionException::notAllowed(__('Only the owner of an active provider can subscribe it.'));
            }

            return $provider;
        }

        throw SubscriptionException::notAllowed(__('This kind of account cannot subscribe.'));
    }
}
