# Changelog

## 0.2.0

Messages in Arabic and English (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7). New projects only.

- Every message of the module has its Arabic line in `lang/ar.json` (6 lines, loaded by `ModuleServiceProvider`); the language follows `Accept-Language`. `Email` and `Phone` come from identity.
- Test: `ContactArabicTest`. Written, not run.

## 0.1.4

- `ContactMessageSeeder` is removed: it added three made-up messages with Egyptian phone numbers on every `db:seed`, in every environment. The inbox starts empty.

## 0.1.3

- Extends the renamed shell bases (`BaseCRUDController`, `BaseResource`; they were `AdminBaseController` and `AdminResource`). Needs a shell from kit 2026-12-10 or later.

## 0.1.2

- Needs the identity module (`depends`): it keeps a key to `users` or uses the User model. Tests skip when identity is absent.

## 0.1.1

- Admin tests skip when the admin module is not installed.

## 0.1.0

- Extracted from the core: `ContactMessage` model, admin list/show/reply/delete (`admin.contact-messages.*`), the public submit endpoint (`client.contact`, now `Client\ContactController` instead of the core `GeneralController`), requests, resources, services, seeder and migration. Same URLs, route names and permission names as before.
- The core `GeneralController` keeps only the media upload.
- Migration timestamp prefix `2026_11_25_0005xx`.
