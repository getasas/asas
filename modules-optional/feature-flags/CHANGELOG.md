# Changelog

## 0.2.0

Messages in Arabic and English (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7).

- Every message of the module has its Arabic line in `lang/ar.json` (loaded by `ModuleServiceProvider`); the language follows `Accept-Language`.
- Test: `FeatureFlagsArabicTest`.

## 0.1.3

- `FeatureFlagSeeder` can run again: it adds missing flags by key and keeps the value an admin set (it failed with a duplicate key before).

## 0.1.2

- Extends the renamed shell bases (`BaseCRUDController`, `BaseResource`; they were `AdminBaseController` and `AdminResource`). Needs a shell from kit 2026-12-10 or later.

## 0.1.1

- Admin tests skip when the admin module is not installed.

## 0.1.0

- Extracted from the core: `FeatureFlag` model, the database-backed `FeatureFlagService` and `FlagTargetingEvaluator` (runtime evaluation), the admin CRUD and toggle (`admin.feature-flags.*`), the `feature_flags` migration and `FeatureFlagSeeder`. Same URLs, route names and permission names as before.
- The core keeps the `FeatureFlagServiceInterface` contract, the `feature()` helper and a no-op `NullFeatureFlagService` (bound with `bindIf`) that answers `false` for every key and an empty map for the bootstrap payload. This module binds the real service.
- The admin CRUD service is now `FeatureFlagAdminService` (it was `App\Services\Admin\FeatureFlagService`) to avoid the name clash with the runtime service.
- Migration timestamp prefix `2026_11_25_0008xx`.
