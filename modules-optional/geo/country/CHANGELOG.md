# Changelog

## 0.4.0

Arabic and English messages, 2026-12-14. Council: `docs/pieces/council/2026-12-13-arabic-text.md`. New projects only.

- Every message of the module has its Arabic line in `lang/ar.json` (11 lines), loaded by the shell's `ModuleServiceProvider`. The English sentence stays the key; lines the shell already has are not repeated.
- `CountryRequest::attributes()` glued the locale to a field name (`__('Name')." (ar)"`): it is now one sentence with a placeholder, `__('Name (:locale)', ['locale' => ...])`, likewise Slug, Currency and Nationality (same English text).
- Test: `GeoArabicTest` (an admin validation error names the field in Arabic).

## 0.3.5

- `CountrySeeder` seeds Saudi Arabia only (Egypt removed: the kit serves Saudi Arabia for now). Still safe to run twice. Tests use Saudi data. Projects already built are not changed.

## 0.3.4

- `CountrySeeder` can run twice: countries are matched by short name, translations by country and locale (no duplicates).

## 0.3.3

- Extends the renamed shell bases (`BaseCRUDController`, `BaseResource`). Needs a shell from kit 2026-12-10 or later.
- The `Country::search` scope escapes `%` and `_`, also in the translated fields. Test: `CountrySearchEscapeTest`.

## 0.3.2

- Tests skip when the identity module is not installed.

## 0.3.1

- Admin tests skip when the admin module is not installed.

## 0.3.0

- `addresses.country_id`, the Address relation and their tests moved to `links/addresses/`: they are copied in only when the addresses module is installed too (addresses is optional now). Same migration and table shape as before.

## 0.2.0

- **Breaking:** geo now holds countries only. The levels below are separate modules: `geo-region` (the old governorates), `geo-city` (new) and `geo-district` (the old regions, which were really districts).
- One table per migration file. `addresses.country_id` is added by this module with a real foreign key on every driver, set to null on delete (it was cascade). The core addresses table has no geo columns now.
- `GeoSeeder` seeds every installed level; `CountrySeeder` now also stores `phone_starting_number`.
- Removed: `Country::users()` (the users table has no `country_id`), `Country::governorates()`, the orphan `CityTranslation`, the `client.geo.governorates` route and the `GeoService` (its list response is `Support\GeoList`, shared by the levels).

## 0.1.0

- Extracted from the core: countries, governorates and regions with translations, admin CRUD, public `client.geo.*` lookups, seeders, resources, requests and services.
