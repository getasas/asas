# Changelog

## 0.4.0

Arabic and English messages, 2026-12-14. Council: `docs/pieces/council/2026-12-13-arabic-text.md`. New projects only.

- Every message of the module has its Arabic line in `lang/modules/notifications/ar.json` (16 lines), loaded by the shell's `CoreServiceProvider`. The English sentence stays the key; lines the shell or identity already has are not repeated.
- The "new user registered" notice to the admins is written in each admin's own language (`User::preferredLocale()`), not in the language of the request that raised it: the text is stored with the notification, so it was fixed in the sender's language before (same English text).
- Push and the admin "send" route carry the text the admin typed; nothing else to translate there.
- New test `NotificationsArabicTest` (mark all read with `Accept-Language: ar` and `en-US`; the scenario written in Arabic for an Arabic admin and in English for the others). Written, not run.

## 0.3.1

- Test fix: `PushDeliveryTest` no longer errors in `tearDown` when `setUp` skips (no devices module); the error left a database transaction open and failed 104 tests that follow when notifications is installed alone.

## 0.2.0

- Push delivery through FCM HTTP v1 as the `push` install option (`none` default, `fcm`): thin client, one queued job per device token, a device is deleted only on `UNREGISTERED`, fake driver for tests, `push:check` command. Verified with fakes only.
- Push is added also when the payload names channels; `'push' => false` opts out. Sent only to the identity `User` model. `push:check` fails clearly without the devices module; the kit warns at install (`W_PUSH_NO_DEVICES`).
- Fix: the admin send route passed an array where `GeneralNotification` takes the message text; it now sends `body` with the `title`.

## 0.1.2

- Needs the identity module (`depends`): it keeps a key to `users` or uses the User model. Tests skip when identity is absent.

## 0.1.1

- Admin tests skip when the admin module is not installed.

## 0.1.0

- First release as a copy-in module, moved out of the template. The dead scenario registry was removed; client and shared routes load only when the client route group is defined.
