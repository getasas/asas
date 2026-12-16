---
name: laravel-patterns
description: "Laravel 12/13 patterns as used in this kit: thin controllers, services that return data, Form Requests, API Resources, Eloquent (eager loading, scopes, casts, transactions), migrations, jobs and after-commit side effects, caching. Use when designing or writing any backend code, before inventing a new structure."
---

# Laravel Patterns (this kit)

Match the existing structure first (`.docs/ARCHITECTURE.md`, neighbouring files). Add a layer only when something calls it.

## Layers

```
Route (named) -> Middleware (auth:api, active, rbac.auto)
  -> Controller (thin: request in, json() out)
    -> FormRequest (validation)
    -> Service (business logic; returns data or models, never a response)
      -> Model / Query (Eloquent)
    -> Resource (output shape)
  Side effects -> Job / Event / Notification, dispatched after commit
```

- **Controllers:** no business logic, no queries beyond a simple lookup, no `try/catch` for flow. Reply with `json($data, $message)` which gives `{status, message, data}`. CRUD controllers extend the base controller and are config-driven (see the stubs); generate with `php artisan make:crud`.
- **Services:** one per use case or resource, in `app/Services/{Admin,Client,Shared}`; reads and writes may be split into `Queries/` and `Commands/`. They take validated data, own the transaction, throw domain exceptions (`app/Core/Exceptions`) on refusal. Return arrays, models or paginators.
- **Actions** (`app/Domain`) for a single reusable operation shared by several services. **Value objects and enums** for fixed vocabularies and money-like values. Do not create an interface for one implementation.
- **FormRequests** extend `ApiMasterRequest`; rules in `rules()`, readable names in `attributes()`. Use `$request->validated()` only.
- **Resources** shape every response. Never return a model directly.

## Routes

- One file per audience in `routes/api/v1/` (`admin`, `client`, `guest`, `shared`). Every route has a name; admin permission is derived from it.
- The middleware comes from modules (`modules` in `.docs/kit/kit.profile.json`): `auth:api` and `active` from `identity`, `rbac.auto` from `admin`. Use only what is installed; without `admin` there is no admin audience.
- `Route::apiResource('products', ProductController::class)->names('admin.products')`. Keep verbs RESTful; custom actions are a named POST (`orders/{order}/cancel`).
- Scope bindings to the owner on user routes. Version in the prefix; never break a released endpoint, add a field or a new version.

## Eloquent

- Eager load what a resource reads (`with([...])`, `load`); `Model::preventLazyLoading(! app()->isProduction())` is a good guard. Select needed columns on big lists; `paginate`, never unbounded `get()` on user-facing lists; `chunkById`/`lazyById` for batch work.
- Whitelist on the model: `$searchableFields` (search and `filters[field]`) and `$sortableFields` (sort; without it the searchable fields are sortable); anything not listed is ignored. A service that uses `toggle()` lists its boolean columns in `$toggleable` (empty by default; any other column throws).
- Casts in `casts()` (enums, `datetime`, `encrypted`, arrays). Scopes (`scopeActive`) for repeated filters. Soft deletes only when history matters.
- Money in integer minor units or `decimal` with a cast, never float.
- Multi-step writes: `DB::transaction(fn () => ...)`; use `lockForUpdate()` for balances and stock.

## Side effects

- Notifications, emails, SMS, webhooks, cache busts and third-party calls run **after commit**: `DB::afterCommit(...)`, `dispatch(...)->afterCommit()`, or `ShouldDispatchAfterCommit` on events. Never inside the open transaction.
- Jobs are idempotent, have `tries`/`backoff`/`timeout`, and take ids not big models. Failures are logged with context; do not swallow exceptions silently.
- Observers for model lifecycle rules already registered (check `ObserversRegisteredTest`); register new ones in the provider.

## Migrations

- `php artisan make:migration create_x_table`; timestamped, one concern each, real `down()`. Never edit a shipped migration: add a new one. Foreign keys with explicit `onDelete`, indexes for every filtered or joined column, `unique` where the rule says so.
- Translatable models use the `{model}_translations` table pattern the kit already has.

## Config, cache, i18n

- `env()` only in `config/*.php`; code reads `config()`. Settings and feature flags go through their services, not new env switches.
- Cache with keys that include the version/tenant/locale; bust on write. Do not cache per-user data under a shared key.
- User-facing strings through `__()` with placeholders; add keys for every locale in `config('translatable.locales')`.

## Style

- `declare(strict_types=1);` in new files, typed properties, return types, `readonly` where it fits, early returns, constructor injection.
- Pint format. Names say what, not how (`ApproveWithdrawal`, not `Handler2`).

---

_Based on `laravel-patterns` by Affaan Mustafa (MIT, https://github.com/affaan-m/ECC) and `laravel-best-practices` from the agent-skills collection by Asyraf Hussin (MIT, https://github.com/AsyrafHussin/agent-skills), rewritten for this kit. Licence texts: Asas, `THIRD-PARTY-NOTICES.md`._
