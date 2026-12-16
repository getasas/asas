# Changelog

## 0.2.0

Messages in Arabic and English (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7). New projects only.

- Every message of the module has its Arabic line in `lang/ar.json` (9 lines, loaded by `ModuleServiceProvider`); the language follows `Accept-Language`.
- The translated fields are named with one sentence each (`Question (:locale)`, `Answer (:locale)`, `Title (:locale)`, `Content (:locale)`) instead of a translated word glued to the locale (same English text).
- Test: `StaticPagesArabicTest`. Written, not run.

## 0.1.4

- `StaticPageSeeder` and `FAQSeeder` are removed (they were registered nowhere and held e-commerce text with Egyptian pounds). A project starts with no page and no question; create them in the admin before launch.
- New page type `terms`: the module listed terms and conditions but could not store them.
- Admin create and update refuse a page type that is not in the list with 422 (it was a 500).

## 0.1.3

- Extends the renamed shell bases (`BaseCRUDController`, `BaseResource`; they were `AdminBaseController` and `AdminResource`). Needs a shell from kit 2026-12-10 or later.

## 0.1.2

- Seed text shows the amount in SAR instead of EGP.

## 0.1.1

- Admin tests skip when the admin module is not installed.

## 0.1.0

- Extracted from the core: `static_pages` and `f_a_q_s` tables with translations, admin CRUD (`admin.pages.*`, `admin.faqs.*`), public `client.content.faqs` and `client.content.page`.
- Same URLs, route names and permission names as before. Seeders in `Modules\StaticPages\Database\Seeders` (`FAQSeeder`, `StaticPageSeeder`), not called automatically.
