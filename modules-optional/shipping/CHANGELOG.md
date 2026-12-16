# Changelog

## 0.3.0

Messages in Arabic and English (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7).

- Every message of the module has its Arabic line in `lang/ar.json` (loaded by `ModuleServiceProvider`); the language follows `Accept-Language`.
- The translated name and slug fields are one sentence each (`Name (:locale)`, `Slug (:locale)`) instead of a word glued to the locale; the English text is unchanged.
- Test: `ShippingArabicTest`.

## 0.2.3

- `ShippingZoneSeeder` seeds five Saudi zones (Central, Western, Eastern, Southern, Northern) over the Saudi cities; the Egyptian zones are gone. Safe to run twice.

## 0.2.2

- Extends the renamed shell bases (`BaseCRUDController`, `BaseResource`; they were `AdminBaseController` and `AdminResource`). Needs a shell from kit 2026-12-10 or later.

## 0.2.1

- Admin tests skip when the admin module is not installed.

## 0.2.0

- **Breaking:** zones attach to cities (`cities.shipping_zone_id`, owned by this module), not to the old regions. Depends on `geo-city`. `city_ids` on the admin API sets a zone's cities. One table per migration file; real foreign keys on every driver; `country_id` is required.

## 0.1.0

- Extracted from the core: `ShippingZone` and `ShippingZoneTranslation`, admin CRUD (`admin.shipping-zones.*`), resources, request, service, seeder and the `shipping_zones` migration. Same URLs, route names and permission names as before.
- Depends on `geo`: a zone belongs to a country and has regions, so `country` and `regions` are plain relations now (no `ModelRelations` guards).
- Adds `Country::shippingZones` and `Region::shippingZone` through `ModelRelations`; geo no longer knows about zones. `regions.shipping_zone_id` is a plain column in geo; this module restores the foreign key on MySQL (migration `000602`, skipped on SQLite).
- Migration timestamp prefix `2026_11_25_0006xx`.
