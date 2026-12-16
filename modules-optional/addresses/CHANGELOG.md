# Changelog

## 0.2.0

Arabic and English messages, 2026-12-14. Council: `docs/pieces/council/2026-12-13-arabic-text.md`. New projects only.

- Every message of the module has its Arabic line in `lang/modules/addresses/ar.json` (19 lines), loaded by the shell's `CoreServiceProvider`. The English sentence stays the key; lines the shell or identity already has are not repeated.
- `AddressRequest::attributes()` also names `phone_code`, `street_name`, `building_number` and `notes`, so validation errors name them in either language.
- New test `AddressArabicTest` (list addresses with `Accept-Language: ar` and `en-US`; a field name in a validation error in Arabic). Written, not run.

## 0.1.1

- Needs the identity module (`depends`): it keeps a key to `users` or uses the User model. Tests skip when identity is absent.

## 0.1.0

- First release as a copy-in module, moved out of the template unchanged: model, request, controller, command and query services, migration.
- Client routes load only when the client route group is defined (accounts). The relation and the account-deletion entry are registered in `AddressesServiceProvider`. The geo columns come from each geo level's `links/addresses/`.
- `AddressTest` now also checks that deleting the account removes its addresses (moved here from the account deletion test).
