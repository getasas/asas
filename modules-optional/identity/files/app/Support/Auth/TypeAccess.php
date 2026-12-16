<?php

declare(strict_types=1);

namespace App\Support\Auth;

use Illuminate\Routing\Route;
use Illuminate\Support\Str;

/**
 * Which account may be signed in on which route. Asked by the api guard on every use of the user, so it holds
 * for every route of every module, including ones written later: nothing to add to a route file.
 *
 *   built-in types   every route except the extra types' own `<type>.*`
 *   extra app type   its own `<type>.*`, identity.shared_type_routes, identity.type_routes.<type>
 *   extra staff type admin/auth/login, `admin.*` routes under rbac.auto, identity.type_routes.<type>
 *   anything else    nothing (a type that was taken out of the option keeps no access)
 *
 * Outside a routed request (console, queue) there is no route and nothing is refused.
 */
final class TypeAccess
{
    public static function allows(?string $userType, mixed $route): bool
    {
        if (! $route instanceof Route) {
            return true;
        }

        $name = (string) $route->getName();

        if ($userType === null || $userType === '' || in_array($userType, UserTypes::BUILT_IN, true)) {
            return UserTypes::ownerOf($name) === null;
        }

        $createdBy = UserTypes::createdBy($userType);

        if ($createdBy === null) {
            return false;
        }

        if (Str::is((array) config('identity.type_routes.'.$userType, []), $name)) {
            return true;
        }

        if ($createdBy === UserTypes::STAFF) {
            return $name === 'admin.auth.login'
                || (str_starts_with($name, 'admin.') && in_array('rbac.auto', (array) $route->middleware(), true));
        }

        return str_starts_with($name, $userType.'.')
            || Str::is((array) config('identity.shared_type_routes', []), $name);
    }
}
