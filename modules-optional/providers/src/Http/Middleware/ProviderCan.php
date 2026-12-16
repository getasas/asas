<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Providers\Exceptions\ProviderForbidden;
use Modules\Providers\Exceptions\ProviderHasDebt;
use Modules\Providers\Exceptions\ProviderNotActive;
use Modules\Providers\Models\Provider;
use Modules\Providers\Models\ProviderMember;
use Modules\Providers\Services\ProviderMoney;
use Modules\Providers\Support\Abilities;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * `provider.can:<ability>`: the user must be a member of the provider in the URL (`{provider}`), the provider's
 * status must allow the ability, the member's role must grant it, and, with block-on-debt on, a provider that owes
 * the platform cannot take new work.
 *
 * Membership is checked against the provider in the URL on EVERY request (route binding alone would let any
 * logged-in user read any provider). A non-member gets 404, not 403, so provider ids are not probed.
 * Provider routes never use rbac.auto: that is for platform staff.
 */
class ProviderCan
{
    public function __construct(private readonly ProviderMoney $money) {}

    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $user = $request->user();

        if ($user === null) {
            throw new HttpException(401, __('Unauthenticated'));
        }

        $param    = $request->route('provider');
        $provider = $param instanceof Provider ? $param : Provider::query()->find($param);
        $member   = $provider === null ? null : ProviderMember::query()->where('provider_id', $provider->getKey())->where('user_id', $user->getKey())->first();

        if ($provider === null || $member === null) {
            throw new NotFoundHttpException;
        }

        if (! Abilities::allowedInStatus($provider->status, $ability)) {
            throw new ProviderNotActive($provider->status);
        }

        if (! Abilities::allows($member->role, $ability)) {
            throw new ProviderForbidden($ability);
        }

        if (config('providers.block_on_debt') && in_array($ability, (array) config('providers.new_work_abilities'), true) && $this->money->hasOverdueDebt($provider)) {
            throw new ProviderHasDebt;
        }

        $request->attributes->set('provider', $provider);
        $request->attributes->set('provider_member', $member);

        return $next($request);
    }
}
