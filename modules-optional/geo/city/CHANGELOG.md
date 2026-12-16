# Changelog

## 0.3.0

Arabic and English messages, 2026-12-14. Council: `docs/pieces/council/2026-12-13-arabic-text.md`. New projects only.

- Every message of the module has its Arabic line in `lang/ar.json` (5 lines), loaded by the shell's `ModuleServiceProvider`. Lines the shell or geo already has are not repeated.
- `CityRequest::attributes()` uses `__('Name (:locale)', ...)` and `__('Slug (:locale)', ...)` instead of a name glued to the locale (same English text).

## 0.2.4

- `CitySeeder` seeds 19 Saudi cities (regional capitals plus Jeddah, Taif, Al Khobar, Al Hofuf, Jubail, Khamis Mushait) with their regions; the Egyptian cities are gone. Safe to run twice.

## 0.2.3

- Extends the renamed shell bases (`BaseCRUDController`, `BaseResource`; they were `AdminBaseController` and `AdminResource`). Needs a shell from kit 2026-12-10 or later.

## 0.2.2

- Tests skip when the identity module is not installed.

## 0.2.1

- Admin tests skip when the admin module is not installed.

## 0.2.0

- `addresses.city_id`, the Address relation and their tests moved to `links/addresses/`: they are copied in only when the addresses module is installed too (addresses is optional now). Same migration and table shape as before.

## 0.1.0

- New module: cities of a country, plus the first kit link (`links/geo-region`).
