---
name: new-crud
description: "Add a new admin CRUD (model, migration, factory, controller, request, service, routes, permissions, tests) to this kit. Use when asked to add a resource, entity or module such as 'add Brands' or 'new Coupon CRUD', or whenever a new table needs an admin API."
---

# New admin CRUD

The kit has `php artisan make:crud {Name} [--context=Admin|Client]`. It scaffolds **three files only**: controller, FormRequest, service. The model, migration, factory, route, permission and tests are yours. Follow in order.

**Check the installed modules first** (`modules` in `.docs/kit/kit.profile.json`). The admin steps need the `admin` module (`rbac.auto`, `config/rbac.php`, `permissions:sync`, `tests/Feature/RbacTest.php`) and `identity` (`auth:api`, `active`, users). The `Category` example comes from `categories`.
- Without `admin`: there is no admin API. Ask the user whether to add the module (the kit's add-module command) or build the resource on client routes with ownership checks; then skip step 4 and the 403-permission test.
- Without `identity`: there are no users or logged-in routes. Stop and ask the user; do not invent a guard.
- Without `categories`: copy the shape from any model that uses `SearchAndFilterAbilities` (`grep -rl SearchAndFilterAbilities app/Models`).

## 1. Model, migration, factory (manual)

```bash
php artisan make:model Brand -mf
```
- Migration: columns, indexes, FKs with `onDelete`, `is_active` if the admin toggles it. Never edit a shipped migration.
- Model: copy the shape of an existing one (e.g. `Category`): `SearchAndFilterAbilities`, and `$searchableFields` (search and `filters[field]`) and, when sorting should allow fewer fields, `$sortableFields` (a field not listed is silently ignored). If the service calls `toggle()`, list the columns in its `$toggleable`. Translatable text uses the `Translatable` trait, `$translatedAttributes` and a `{model}_translations` table (see `model-translation.stub`). Media via `HasMedia` + `$media_keys`. Prefer `$fillable`; the kit's CRUD models use `$guarded = []`, so the request rules are then the only gate.
- Factory with valid defaults; add states (`inactive`).
- `php artisan migrate` (ask the user before running it on a shared database).

## 2. Generate

```bash
php artisan make:crud Brand            # context Admin (default)
php artisan make:crud Wishlist --context=Client
```
Creates `Http/Controllers/Api/V1/{Context}/BrandController.php` (config-driven, extends `BaseCRUDController`), `Http/Requests/{Context}/Brand/BrandRequest.php` (one request for store and update), `Services/{Context}/BrandService.php` (extends `BaseCRUDService`, hooks `beforeSave`, `syncRelations`, `afterSave`, `beforeDestroy`, `afterDestroy`). Existing files are not overwritten.

## 3. Finish what the generator does not

- **Route:** add a file `routes/api/v1/admin/<feature>.php` (every file in that folder is loaded under `/api/v1/admin`), with the route inside an `auth:api, active, rbac.auto` group and a name prefix:
  `Route::middleware(['auth:api', 'active', 'rbac.auto'])->group(fn () => Route::apiResource('brands', BrandController::class)->names('admin.brands'));`
  Client routes go in `routes/api/v1/client/<feature>.php` the same way (`auth:api, active, geo.context`).
- **Request:** the stub only has `name` per locale and `is_active`. Add rules for every real column: `max` on strings, `exists:` for FKs, `Rule::unique(...)->ignore($model)` on update. Remove the translation loop if not translatable; uncomment `MediaExists` if media.
- **Controller:** set `with` and `load` to the relations the response reads (no N+1); drop `translations` if not translatable.
- **Service:** remove `SyncsTranslations` if not translatable; put side effects in `afterSave` (after commit), refusals as domain exceptions.
- **Resource** (if the default shape leaks or lacks fields): add an API Resource and wire it in the controller config.

## 4. Permissions

Permission = route name. Run `php artisan permissions:sync` so `admin.brands.*` rows exist (it also removes stale ones), then give the role the permissions in the admin UI or the role seeder. Without this every non-super admin gets 403. Do not add manual permission rows.

## 5. Tests (same task)

`tests/Feature/Admin/BrandTest.php`: index/show/store/update/destroy as an authorized admin; 401 unauthenticated; 403 admin without the permission; 422 on invalid input and on a unique clash; filter/search/sort on the whitelisted fields; the envelope `{status, message, data}`. Use the factory. Model on `tests/Feature/RbacTest.php`.

## 6. Verify and sync

```bash
php artisan test --filter=Brand
php artisan route:list --name=admin.brands
vendor/bin/pint <changed files>
```
Update the Postman collection (`.docs/*.postman_collection.json`, named after the project; `PostmanCollectionCommand` exists) and `.docs/current-status.md`. Run `test-guard` on the new tests. No full suite unless asked.
