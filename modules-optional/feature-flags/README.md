# Feature flags module (`kit/feature-flags` 0.1.0)

Server-side feature toggles stored in `feature_flags`, with optional targeting rules (country, version, segment, percentage). Evaluation is cached with a version counter, so a flag check costs no query after the first load.

## Install

`asas new <name> --module feature-flags` (also part of the `standard` preset) copies this folder to `backend/modules/FeatureFlags` and runs `composer require kit/feature-flags:@dev`. Then `php artisan migrate` and `php artisan permissions:sync`.

Needs core: `FeatureFlagServiceInterface`, the `feature()` helper, `ModuleServiceProvider`.

## Endpoints

| Method and path | Route name |
|---|---|
| `GET /api/v1/admin/feature-flags` | `admin.feature-flags.index` |
| `POST /api/v1/admin/feature-flags` | `admin.feature-flags.create` |
| `PUT /api/v1/admin/feature-flags/{id}` | `admin.feature-flags.update` |
| `DELETE /api/v1/admin/feature-flags/{id}` | `admin.feature-flags.delete` |
| `POST /api/v1/admin/feature-flags/{id}/toggle` | `admin.feature-flags.toggle` |

The flag map also reaches clients in `GET /api/v1/config/bootstrap` (`features`).

## Usage

```php
if (feature('checkout_v2')) {
    // new flow
}
```

`targeting_rules` example: `[{"type":"country","values":["EG","SA"]},{"type":"percentage","value":50,"seed":"checkout_v2"}]` (all rules must pass).

## Behaviour without this module

The core binds `NullFeatureFlagService`: `feature('x')` is always `false`, the bootstrap `features` key is an empty map, `invalidate()` does nothing. The routes and the table are absent.
