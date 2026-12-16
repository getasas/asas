# Changelog

## 0.3.1

Migration file re-dated into the past, same order among all modules: `2026_12_16_002000` (add_banner_fields_to_sliders_table, was `2027_01_15_000100`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

## 0.3.0

Upgrades 0.2 with `php artisan migrate` (one new migration, `2027_01_15_000100`).

- Start and end dates, audience (`all`, `guests`, `clients`), placement (`SLIDERS_PLACEMENTS`), a web link or an app record (`provider`, `offer`).
- Option `provider-banners` (off): providers ask for banners, admins approve them in approvals.
- The image rows of slides now use the `slider` morph alias (the migration renames them). Audit rows written before keep the class name.
- The public list: sorted by `sort_order` then newest (it ignored `sort_order` before), returns the image URL (it did not before), and only the banners of `?placement=` (default `home`).
- The admin `link` must be http or https.

## 0.2.0

Messages in Arabic and English (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7). New projects only.

- Every message of the module has its Arabic line in `lang/ar.json` (7 lines, loaded by `ModuleServiceProvider`); the language follows `Accept-Language`. A slide is "البنر" in Arabic.
- Test: `SlidersArabicTest`. Written, not run.

## 0.1.5

- `SliderSeeder` is removed: it published three made-up promotions (with example.com links) in every environment. The list starts empty.

## 0.1.4

- `SliderSeeder` can run again: a sample slide with the same title is skipped (it made duplicates on every `db:seed`).

## 0.1.3

- Extends the renamed shell bases (`BaseCRUDController`, `BaseResource`; they were `AdminBaseController` and `AdminResource`). Needs a shell from kit 2026-12-10 or later.

## 0.1.2

- Seed text shows the amount in SAR instead of EGP.

## 0.1.1

- Admin tests skip when the admin module is not installed.

## 0.1.0

- Extracted from the core: `Slider` model, admin CRUD (`admin.sliders.*`), the public listing (`client.content.sliders`, now `Client\SliderController` instead of the core `ContentController`), resources, request, services, seeder and migration. Same URLs, route names and permission names as before.
- The core `ContentController` and `ContentService` are gone (they only held sliders).
- Migration timestamp prefix `2026_11_25_0004xx`.
