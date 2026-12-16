# Changelog

## 0.2.0

Messages in Arabic and English (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7).

- Every message of the module has its Arabic line in `lang/ar.json` (loaded by `ModuleServiceProvider`); the language follows `Accept-Language`. The field names come from identity (`depends`).
- Test: `DevicesArabicTest`.

## 0.1.1

- Needs the identity module (`depends`): it keeps a key to `users` or uses the User model. Tests skip when identity is absent.

## 0.1.0

- Extracted from the core: `Device` model, `devices` table, `client.notifications.device` route and request. Same URL and route name.
- First module to use the `UserRelations` registry; core auth skips device handling when the module is absent.
- Fix: the table now has `device_id` and accepts type `web` (the old migration had neither).
