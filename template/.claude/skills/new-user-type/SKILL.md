---
name: new-user-type
description: "Add a new kind of account (delivery, merchant, manager...) with its login, profile and routes to this kit. Use when a project needs a user type beyond super_admin, supervisor, client and guest."
---

# New user type

**Extra types are a setting, not code.** The `identity` module reads them from `IDENTITY_USER_TYPES` (option `identity.user-types`, chosen at install; default `none`). Do not add a `UserType` case, a login route or a guard check by hand: a type written that way is refused on every route. There is no `make:user-type` generator.

**Check first** (`modules` in `.docs/kit/kit.profile.json`): everything here needs `identity`; without it, stop and ask the user. Then read the current list in `backend/.env` (`IDENTITY_USER_TYPES`).

## 1. Decide (ask the user when unclear)

| Kind | Use it when | Account made by | Signs in at |
|---|---|---|---|
| `name:self` | an app user who registers (driver, merchant) | the person | `/api/v1/name/auth/*` |
| `name:admin` | an app user the business creates | an admin, `admin/name-accounts` | `/api/v1/name/auth/*` |
| `name:staff` | someone who works in the admin panel (manager, accountant) | an admin, with a role | `/api/v1/admin/auth/login` |

- `admin` and `staff` need the `admin` module; without it only `self` works.
- Names: lowercase letters and dashes. Built-in types and route names (`client`, `admin`, `user`, `provider`, `auth`, `profile`...) are refused.
- One email or phone is one account: the same person cannot be both a client and the new type with one address. Say this to the user if it may matter.
- A business that sells through the app (own services, money, members) is the `providers` module, not a user type.
- A staff type that only needs other permissions than a supervisor may need no new type at all: a role is enough.

Changing who can sign in is a decision-gate item: confirm with the user and record a file in `.docs/decisions/`.

## 2. Turn it on

1. Set the list in `backend/.env` and add the same line to `backend/.env.example`: `IDENTITY_USER_TYPES=driver:self,manager:staff`. Every environment (staging, production) needs it too: tell the user.
2. `php artisan optimize:clear`, then `php artisan route:list --name=driver` shows the new sign-in and profile routes.
3. Staff or admin-created types: `php artisan permissions:sync`, then give a role the `admin.<name>-accounts.*` permissions that should manage them, and give staff their role.

This already gives: sign-in, verify, password reset, refresh, logout, profile, attempt limits, the admin screens for the accounts, and refusal of every other type's token (403 `wrong_user_type`). Do not repeat any of it.

## 3. What is still yours to build

- **The type's own endpoints:** `routes/api/v1/shared/<name>.php`, `->prefix('<name>/...')`, route names starting `<name>.`, `->middleware(['auth:api', 'active'])`. A route named any other way is refused to the type. To open an existing route to it, add the route name to `type_routes` in `config/identity.php`, e.g. `['driver' => ['client.orders.*']]`.
- **Its own data:** an extra table (`driver_profiles`) written in the same transaction as what needs it. Never mass-assign `user_type`, `role_id` or `is_active` from a request.
- **Staff screens:** `admin.*` routes under `rbac.auto`, then `permissions:sync`.
- **Notifications:** broadcasts and admin notifications do not include the new type by themselves; check `NotifyOrchestrator` and any "all users of type X" query (`notifications` module).
- **Outside the api guard** (web routes, broadcasting channels): the type check does not run there; check `user_type` yourself.
- Postman entries, sample accounts for local use (no real passwords).

## 4. Rules that must keep holding

- The type is set by the server from the route, never from a request field or header.
- Login answers the same for an unknown account, a wrong password and the wrong type.
- Removing a type from the list leaves its accounts with no access; move or delete them first.
- Deny by default: a route without a name is closed to every extra type.

## 5. Tests (same task) and finish

Feature tests set the list before the app boots (`phpunit.xml` pins `none`): copy `createApplication()` from `tests/Feature/UserTypesTest.php`. Cover your endpoints with the right type, a client token refused (403), your type refused on client and admin routes. Run targeted: `php artisan test --filter=<Name>`. Then Pint, Postman collection, `.docs/current-status.md`, and `laravel-security` section 9.
