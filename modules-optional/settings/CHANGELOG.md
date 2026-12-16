# Changelog

## 0.2.0

Messages in Arabic and English (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7). New projects only.

- Every message of the module has its Arabic line in `lang/ar.json` (9 lines, loaded by `ModuleServiceProvider`); the language follows `Accept-Language`.
- `GET /client/settings` answers `locale` with `APP_LOCALE` when the user saved none (it was always `en`).
- `PUT /client/settings` checks `locale` against `config('app.locales')`; it read `app.available_locales`, which no longer exists, and so always fell back to its own list.
- Test: `SettingsArabicTest`. Written, not run.

## 0.1.4

- `AppConfigSeeder` adds missing keys only: it overwrote every value an admin had changed on each `db:seed`.
- No made-up contact data: support email, phone, WhatsApp and social links start empty (they held Egyptian numbers and `myapp` links); the description is empty and the app name comes from `APP_NAME`.
- The unused e-commerce keys `limits.min_order_amount`, `limits.max_cart_items`, `limits.free_shipping_threshold` and `ui.home_sections_order` are no longer seeded. The bootstrap `limits` map is empty until the project adds a key.

## 0.1.3

- Seeded `app.default_currency` reads the project currency (`config/project.php`) instead of EGP.

## 0.1.2

- Tests skip when the identity module is not installed.

## 0.1.1

- Admin tests skip when the admin module is not installed.

## 0.1.0

- Extracted from the core: `AppConfig` model (table `app_configs`), admin settings listing and bulk update (`admin.settings.*`), client preferences (`client.settings.view`, `client.settings.update`: locale and notifications toggle), `AppConfigSeeder` and the `app_configs` migration. Same URLs, route names, permission names and middleware as before (the client routes keep `geo.context`).
- The bootstrap payload (`ui`, `limits`, `urls`) used to query `AppConfig` directly. It now reads through the core contract `App\Contracts\Settings\AppConfigReaderInterface`; the core binds `NullAppConfigReader` (empty groups, with `bindIf`) and this module binds the database-backed `AppConfigReader`.
- AppConfig belongs here and not with feature flags: the admin settings endpoints are its only writer.
- Migration timestamp prefix `2026_11_25_0009xx`.
