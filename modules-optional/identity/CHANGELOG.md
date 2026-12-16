# Changelog

## 0.11.1

Migration files re-dated into the past, same order among all modules: `2026_12_16_001000` (add_token_version_to_users_table, was `2027_01_04_000100`); `2026_12_16_002400` (add_purpose_to_verifications_table, was `2027_01_21_000100`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

## 0.11.0

Phone numbers of more than one country, 2026-12-15. New projects only; with the default (`966`) every answer and every stored number is the same as before (a test compares the new normalizer with the old one over 340 inputs).

- New option `phone-countries` (`VERIFICATION_PHONE_COUNTRIES`, default `966`): Saudi Arabia 966, UAE 971, Kuwait 965, Bahrain 973, Qatar 974, Oman 968, Egypt 20, Jordan 962. A number is stored as its country code plus its national number; the same local number under two codes is two accounts; one number written two ways is one. A number with no country code is the first listed country's. Rules in `config/verification.php`, replaceable with `PhoneRules::resolveUsing()`. The geo module is not read.
- Every call that takes a `login` accepts an optional `phone_code` beside it (`login`, `verify`, `resend-code`, `forgot-password`, `login-code`, `login-code/verify`, the admin code routes), so an app that keeps the country code apart can name the country of a local number.
- `verifications.phone_code` is the country of the number (it was always the configured one).
- `check:production` names a listed country with no rule and warns when other countries are listed with the `taqnyat` driver. Plan check: warning `W_PHONE_COUNTRIES_TAQNYAT`.

## 0.10.0

Admin sign-in by code, 2026-12-15. New projects only; every default keeps today's behaviour.

- New legal option `admin-login` (`IDENTITY_ADMIN_LOGIN`, `password` default | `code` | `both`): see the admin module 0.5.0 for the routes. The code is made for the purpose `admin-login`, so a client's sign-in code never opens the panel and the other way round. `SignInPolicy::adminLoginMode()`, `adminPasswordLogin()`, `adminCodeLogin()`.
- After a code was confirmed on the client door, an admin account is told "Code confirmed." (not "sign in with a password") when the panel has no password route.
- Plan check: warning `W_ADMIN_CODE_NO_SMS` for `admin-login=code` with the `log` or `fake` SMS driver.
- `check:production` also refuses an unknown `IDENTITY_ADMIN_LOGIN`.

## 0.9.0

Sign-up and sign-in by code, admin sign-in by code, international phone numbers. New projects only; every default keeps today's behaviour.

- New option `signup` (`IDENTITY_SIGNUP`, `password` default | `code`). With `code`, sign-up takes no password and people sign in with a one-time code. Migration `2026_12_16_002400_add_purpose_to_verifications_table`.
- New routes `auth/login-code` and `auth/login-code/verify` (client door and each extra app type), present with `signup=code` or `code-signin=on`. A request never creates an account and answers the same for a known and an unknown address (status, body, headers, send caps); every failure of the confirm step is one message.
- `verifications.purpose`: Verification refuses a code whose purpose is not the route's, so a sign-in code never completes a reset, a sign-up or another door, and an old code with no purpose never signs anyone in. A sign-in code is not resent by token.
- `forgot-password` for an account with no password counts as no account when `signup=code`.
- Plan check: warning `W_CODE_SIGNIN_REDUNDANT` for `code-signin=on` with `signup=code`.
- New tests `CodeSignInTest`, `CodeSignInOptionsTest`, `CodeSignInDefaultsTest` (trait `Tests\Concerns\PinsBootEnv` boots the app with an option set). Run in a throwaway project, with the identity tests they touch.

## 0.8.0

Extra user types as an install choice. New projects only.

- New option `user-types` (`IDENTITY_USER_TYPES`, default `none`: nothing changes): `name:self`, `name:admin` or `name:staff`, separated by commas.
- An app type (`self`, `admin`) has its own `/api/v1/<type>/auth/*` and `/api/v1/<type>/profile` (`register` only for `self`) and can use only its `<type>.*` routes, the notification, upload and consent routes, and what `config/identity.php` `type_routes` adds. A `staff` type signs in at `admin/auth/login` and reaches `admin.*` routes under `rbac.auto`.
- The api guard enforces it on every route: a token of the wrong type is nobody on a public route and gets 403 `wrong_user_type` on a protected one; refresh and login refuse it too. An account of a type no longer listed gets no access.
- A sign-up, a confirmed code and a password reset work only on the account's own door; on another door an existing account is not touched.
- `LoginResource` returns no permissions for an extra app type, as for a client.
- Fixed `IdentityArabicTest`: a test request sends `Accept-Language: en-us` unless the header is set empty, so its "no header" case never ran as written.

## 0.7.1

- `AuthService::registerDevice()` is public, so another sign-in method (social-login) registers the device the same way.

## 0.7.0

Arabic and English messages. Council: `docs/pieces/council/2026-12-13-arabic-text.md`. New projects only.

- Every message of the module has its Arabic line in `lang/modules/identity/ar.json` (53 lines), loaded by the shell's `CoreServiceProvider`. The English sentence stays the key.
- The language of an answer comes from `Accept-Language`, then `APP_LOCALE` (the shell's `SetLocale`). The saved `users.locale` is no longer read for a request: `User` implements `HasLocalePreference`, so mail, SMS and queued notifications to a user are written in the saved locale (`preferredLocale()`; an unknown or empty value gives `APP_LOCALE`).
- `LoginResource` and `ProfileResource` answer `settings.locale` with `APP_LOCALE` when the user saved none (it was always `en`).
- Contact change: "This is already the :field on your account." and "This :field is already used by another account." became four whole sentences (phone number, email), so no translated word is put inside another sentence. The English text changed slightly ("the phone number", "the email").
- The notice to the old address after a contact change is written in the user's saved locale.
- Two messages that reached the client in English only are now translated: the default of `AccountDeletionForbidden` and the `PhoneValidationRule` message.
- New test `IdentityArabicTest` (the same endpoint with `Accept-Language: ar`, `en-US` and no header). Written, not run.
## 0.6.2

- `RoleSeeder` can run again: a role whose slug exists is left as it is (every `db:seed` added the four roles again).

## 0.6.1

- A token ended by a password change, a block or ban, or a contact change answers 401 with `data.error_code = "token_revoked"` (the guard flags the request; the shell's `bootstrap/app.php` renders it). An expired or missing token keeps the plain 401, so an app knows to sign in again instead of trying a refresh.

## 0.6.0

Sign-in hardening. New projects only; a project already built is not upgraded.

- **Resend code works:** `resend-code` reads the `token` it validates (it always failed before), takes an optional `login` that must be the address the code went to, and always sends a new code.
- **Codes cannot be guessed or pumped:** 6 digits, kept as a keyed hash; 3 wrong tries kill a code; one live code per address; send caps per address (3 per 10 minutes, 10 per day) and per IP (20 per hour) answer 429 with `Retry-After`. Forgot password for an unknown address answers like a known one and sends nothing. The fixed test code is ignored in production.
- **One stored form per address:** phones `9665XXXXXXXX` (numbers outside Saudi Arabia answer 422), emails lowercased and trimmed, in every sign-in mode. The sample accounts use Saudi numbers and re-seeding no longer duplicates them.
- **Tokens end when they should:** access 60 minutes; refresh accepts an expired token for 60 days from sign-in (not sliding); 30 seconds of grace after a refresh. New `users.token_version` (migration `2027_01_04_000100`) and a `tv` claim: a new password, email, phone, role or user type, a block or a ban ends every older token. `active` now guards refresh and logout. An admin who changes their own password signs in again.
- **Email or phone change needs a code to the new address:** `PUT /profile` refuses `email`, `phone`, `phone_code` (422); new `POST /profile/contact` and `POST /profile/contact/confirm` (in the auth rate limit). Confirm returns a new token and tells the old address.
- `UserFactory` writes `full_name` (it wrote a `name` column that does not exist).
- New env keys, all with defaults: `JWT_TTL` (60), `JWT_REFRESH_TTL` (86400 minutes), `JWT_BLACKLIST_GRACE_PERIOD` (30), `VERIFICATION_CODE_LENGTH` (6), `VERIFICATION_EXPIRES_MINUTES` (10), `VERIFICATION_MAX_ATTEMPTS` (3), `VERIFICATION_SENDS_PER_10_MINUTES` (3), `VERIFICATION_SENDS_PER_DAY` (10), `VERIFICATION_SENDS_PER_IP_HOUR` (20). No new install options.
- Run `php artisan migrate` after installing.

## 0.5.1

- Account deletion no longer clears `search_histories`: the table left the template with the search history feature (kit cleanup), and the missing table made deletion answer 500. The contract test no longer calls the removed search route. New projects only.

## 0.5.0

- Sign-up keeps what it asks for: `register` holds the name and the password hash (never the plain password) with the verification code (new nullable `payload` column on `verifications`, migration `2026_12_15_000100`); `verify` creates the user with them, so password login works right after sign-up. A second register for the same target replaces the waiting data; an expired or used code leaves nothing usable. Only the email or phone the code went to is saved on the account; one given beside it is ignored (it is unproven and unique) and is added later through the profile with its own code. A code that no sign-up produced (for example a forgot-password code for an unknown address) no longer creates an account: it answers 422.
- New option `code-signin` (`IDENTITY_CODE_SIGNIN`, `on|off`, default `off`): whether a confirmed code alone signs an existing account in. Before this, forgot-password then verify always signed the account in; now that needs `on`. With `off`, `verify` of an existing account answers "Code confirmed." with no token (a password reset still works). Projects that relied on the old behaviour set `IDENTITY_CODE_SIGNIN=on`.
- `verify` names the channel used ("Phone verified successfully" or "Email verified successfully"). `is_verified` in the login and profile payloads is true when the email or the phone is verified.
- Run `php artisan migrate` after updating.

## 0.4.0

- `App\Support\Auth\PermissionHolders::for($routeName, $includeSuperAdmins = false)`: the active staff who hold a permission through an active role or directly, for admin inboxes. A name no permission has throws `InvalidArgumentException`. Super admins hold no rows and are left out unless asked for. Additive; no upgrade step.

## 0.3.1

- Registers the morph alias `user` for `App\Models\User`, so polymorphic columns (ledger owners, wallets, notifications) store `user` instead of the class name. For new projects. In a project that already has rows with the class name (database notifications), a lookup by user no longer finds those rows: no upgrade path is provided.

## 0.3.0

- First real Saudi SMS driver: Taqnyat (`SMS_DRIVER=taqnyat`, `TAQNYAT_API_KEY`, `TAQNYAT_SENDER`), ported from a past project. Credentials from env only; verified with `Http::fake` only, not against the live API.
- `php artisan sms:test <phone>` sends one real message through the active driver (the first live check).
- Taqnyat: numbers written with `+` or `00` keep their country code (only local `05...` or bare national numbers get `SMS_DEFAULT_COUNTRY_CODE`); HTTP 429 and 5xx throw `SmsTemporaryFailure` (a queued job retries) while other 4xx stay a failed result.
- The sending layer builds the international number once (`PhoneNumber::international`, from `users.phone_code` when known): the verification route carries `phone_code`, `SmsSender::send` takes it, forgot-password looks it up, and `sms:test` has `--phone-code`. A stored `966512345678` is no longer prefixed again.
- `sms-driver` install option (`log`, `fake`, `taqnyat`; default `log`); `SMS_DEFAULT_COUNTRY_CODE` (default 966).

## 0.2.0

- The login limit moves in as `identity.login-limit`; the `rate-limit` module is removed. Route names are unchanged.
- Sample accounts are seeded only in local and testing; a production check fails if they exist.
- Phone sign-up and sign-in under the `phone` and `both` modes; phones are stored as digits.
- `users.phone` is unique. Projects with duplicate phones get an error from the migration and must clean them first.
- Registration can be closed: the register route and the create-on-verify path answer 403.
- Takeover tests run under email, phone and both.
- Sign-in (`signin`: email, phone, both; default both) and registration (`registration`: open, closed) are install options; a production check names a value outside the choices.

## 0.1.0

- First release as a copy-in module, moved out of the template. No behaviour change.
