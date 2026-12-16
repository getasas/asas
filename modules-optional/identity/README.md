# Module: identity

Users and sign-in: login, register, verify by code, password reset, profile, account deletion, token refresh and logout on a JWT guard, roles and permissions, and the SMS drivers (`log`, `fake`, plug-in providers) with their delivery log.

- **Type:** copy-in. The files in `files/` are copied into `backend/` as they are; classes stay `App\...`. Nothing that already exists is overwritten.
- **Routes:** `/api/v1/client/auth/*` (`login`, `register`, `verify`, `resend-code`, `forgot-password`, `reset-password`, `logout`, `refresh`, and `login-code`, `login-code/verify` with `signup=code` or `code-signin=on`) and `/api/v1/client/profile` (view, update, delete, plus `profile/contact` and `profile/contact/confirm` to change the email or phone with a code). Names start with `client.auth.` and `client.profile.`; the login limit matches them, so they are not renamed.
- **Tables:** `users`, `roles`, `permissions`, the permission and role pivots, `password_reset_tokens`, `sessions`, `personal_access_tokens` and `sms_deliveries`. The migrations keep their original file names so they sort before the modules whose tables point at `users`.
- **Wiring:** `IdentityServiceProvider` (found by folder) defines the logged-in `client` route group (`auth:api`, `active`), registers the `active` alias, `RoleSeeder` and `UserSeeder`, the account erasers, the production checks (JWT secret, SMS driver) and schedules `users:purge-deleted` and `sms:prune`.
- **What the shell keeps:** `CurrentUser`, `RouteGroups`, `ProductionChecks`, `Seeders`, `UserRelations` and `AccountEraser` (the registries other modules call), and the shared packages Media, Notification and Verification, which reach the user model through config and the container.
- **Without it:** a project has no users table, no guard and no logged-in routes; client and admin routes answer 404. Nothing falls back to open.
- **Sample accounts:** `UserSeeder` creates the sample admin and test users (`admin@info.com` and others). Change or remove them before production.
- **Tests:** `OneTimeCodeTest`, `ResendCodeTest`, `TokenRevocationTest`, `ContactChangeTest`, `AccountDeletionTest`, `AccountTakeoverTest`, `ApiContractTest`, `SmsDriverTest`, `TaqnyatSmsDriverTest`, `SmsPruneTest`, `UserRegisteredTest`, `IdentityScheduleTest`, `IdentityProductionChecksTest`, `ObserversRegisteredTest`, `UserRelationsTest`, `CodeSignInTest`, `CodeSignInOptionsTest`, `CodeSignInDefaultsTest`, `PhoneCountriesTest` (feature and unit) and, in the admin module, the `AdminCodeSignIn*` tests.

Add it later: `asas add identity --project <path>`, then `cd backend; php artisan jwt:secret` and `php artisan migrate`.

## Options

Set at install with `-Option identity.<key>=<value>` (or in `.env` later). They are settings read at run time; no code changes per option.

| Key | Choices | Default | Env | What it does |
|---|---|---|---|---|
| `signin` | `email`, `phone`, `both` | `both` | `IDENTITY_LOGIN_FIELD` | Which value users sign up, sign in, verify and reset with. A field the mode does not allow answers 422. Not reversible: users created by phone only cannot sign in if the mode goes back to `email`. |
| `registration` | `open`, `closed` | `open` | `IDENTITY_REGISTRATION` | `closed` makes the register route answer 403 and stops verify from creating users. Existing users can still sign in, verify and reset. Any value other than `open` counts as closed. |
| `login-limit` | `on`, `off` | `on` | `IDENTITY_LOGIN_LIMIT` | `on` limits repeated login attempts (429) with `RATE_LIMIT_LOGIN_PER_MINUTE` (0 also turns it off) and `RATE_LIMIT_AUTH_PER_MINUTE`. Replaces the removed `rate-limit` module; route names are unchanged. |
| `code-signin` | `off`, `on` | `off` | `IDENTITY_CODE_SIGNIN` | `on`: a confirmed code alone signs an existing account in (request it with `forgot-password`, confirm with `verify`; the `login-code` routes below exist too and are the better way, this old way stays so a built project keeps working). With `signup=code` it adds nothing (the plan check says so). `off`: `verify` of an existing account only confirms the code ("Code confirmed", no token), so a password reset still works. Sign-up is not affected: `verify` after `register` always signs the new user in. Admin accounts and banned accounts never sign in by code, with either value. Any value other than `on` counts as off. |
| `signup` | `password`, `code` | `password` | `IDENTITY_SIGNUP` | `password`: sign-up asks for a password, as always. `code`: sign-up asks for a name and an email or phone and no password, and people sign in with a one-time code, see [Sign-in by code](#sign-in-by-code). Choose it at the start. |
| `admin-login` | `password`, `code`, `both` | `password` | `IDENTITY_ADMIN_LOGIN` | How the admin panel signs in. `password`: email or phone and a password, as always. `code`: a one-time code and no password; the password route `admin/auth/login` does not exist. `both`: either. A legal option (the plan needs `acknowledged`): see [Admin sign-in by code](#admin-sign-in-by-code). |
| `phone-countries` | `966`, or country codes separated by commas: `966`, `971`, `965`, `973`, `974`, `968`, `20`, `962` | `966` | `VERIFICATION_PHONE_COUNTRIES` | Which countries' mobile numbers are accepted. `966` (Saudi Arabia only) is today's behaviour. See [Phone numbers of other countries](#phone-numbers-of-other-countries). |
| `user-types` | `none`, or `name:self`, `name:admin`, `name:staff` separated by commas | `none` | `IDENTITY_USER_TYPES` | Extra user types, see [Extra user types](#extra-user-types). |
| `sms-driver` | `log`, `fake`, `taqnyat` | `log` | `SMS_DRIVER` | Who sends the codes. `log` and `fake` are refused in production. `taqnyat` needs `TAQNYAT_API_KEY` and `TAQNYAT_SENDER` (see below). |

`check:production` names a value outside these choices.

## Sign-in by code

Two routes per door, registered when `signup=code` or `code-signin=on`: `/api/v1/client/auth/login-code` and `/api/v1/client/auth/login-code/verify`, and the same under `/api/v1/<type>/auth` for an extra app type.

- `POST login-code {login}`: an email or phone. Always answers 200 with a `verification_token`. An account of this door that is active and not banned gets a code (queued, like every code). An unknown number or email, an account of another door, an admin, an inactive or a banned account gets **no code and no account**, and the answer is the same: status, body, headers, and the same send caps (an unknown address counts, so the caps do not tell either). Sign-up and sign-in never share a route: this route never creates an account.
- `POST login-code/verify {login, code, token}`: signs in (the login payload and a token, device fields as in `login`). Every failure is one message and one status (422: wrong code, expired, used, made-up token, wrong login, an account refused since the code was sent). The route is limited per login and IP like `login`.
- **Codes stay what they were:** hashed, 10 minutes, 3 wrong tries, single use, sends capped per address and per IP. A new column `verifications.purpose` says what a code is for (`login`; `admin-login` with the admin module). **Verification refuses a code whose purpose is not the route's purpose:** a sign-in code never completes a sign-up, a password reset, a contact change or the other door, and a code with no purpose (every code made before this version, every sign-up and reset code) never signs anyone in. The purpose is also part of what is hashed. A sign-in code is not resent with `resend-code`: ask again.
- **Timing:** the code is queued for an account that gets one, and nothing is sent for one that does not, so the answer does not wait for the SMS or mail in either case. What remains: a known account costs one more database write than an unknown one, a difference of milliseconds that sits behind the caps.
- **`signup=code`:** `register` takes `full_name` and an email or phone (and `phone_code`), no password; a password sent is ignored and never stored. `verify` after `register` creates the account (password empty) and signs in. `login`, `forgot-password` and `reset-password` stay for accounts that have a password (made by an admin, or before you chose code), so switching strands nobody; `forgot-password` for an account with no password counts as no account, so a reset never gives a code-only project a password. Accounts made with no password (here, and by social-login) cannot use `login`.
- Places that assumed a password: the sign-up request (no password rule with `code`), `verify` (creates an account with no password), `forgot-password`, account deletion (already asked `confirm=true` when there is no password), contact change (a code, never the password), social-login (already has accounts without a password), `UserSeeder` and demo-data (they set a password for sample accounts only, in local and testing). The admin module's password fields are the admin-login option.
- **A project must have a working sender before launch:** with `signup=code` the code is the only way in, so `check:production` already refuses `SMS_DRIVER=log|fake`, and email codes need a mail driver.

## Admin sign-in by code

Option `admin-login` (`code` or `both`). The admin module adds `POST /api/v1/admin/auth/login-code` and `login-code/verify` (names `admin.auth.login-code`, `admin.auth.login-code.verify`); with `code` the password route `admin/auth/login` is not registered at all (404), with `both` it stays. The same machinery as [Sign-in by code](#sign-in-by-code), with its own purpose, `admin-login`:

- An email or a phone, whatever `signin` says (the panel always took both). Only an admin account that is active and not banned gets a code; an unknown address, a client, a suspended or banned admin get the same answer, the same send caps and no code, and an admin is never created. A request counts against the same limits whether or not the admin exists.
- A code of the admin door never signs a client in, and a client's code never signs an admin in (the client door refuses admins too). A code from before the `purpose` column, a password-reset code and a sign-up code are refused at this door. Every failure of the confirm step is one message. The sign-in is written to the log (`Admin code sign-in`, user id and IP).
- **What must be true before you choose `code`:** every admin account has an email or phone that its owner controls (the code goes there, and the first code confirms it), and the sender works in production (`SMS_DRIVER` is a real provider, a mail driver is set; `check:production` refuses `log` and `fake`). An admin with neither an email nor a phone cannot get in. The plan check warns (`W_ADMIN_CODE_NO_SMS`) when `admin-login=code` is set with the `log` or `fake` SMS driver.
- **The first admin:** the kit has no first-admin command; make the first account by hand (a `super_admin` with an email or phone). With `code` it needs no password. The sample admin `admin@info.com` (local and testing only) keeps its password and also signs in by code, so a project can start on `both` and switch to `code` once a code reaches a real inbox. A mistyped admin email gives the code to someone else: check it when you create an admin.
- **Locked out:** set `IDENTITY_ADMIN_LOGIN=both`. Nothing else is stored, so the password routes come back and passwords set earlier work again. The kit builds no other break-glass door on purpose.
- The admin screens that took a password: with `code` a supervisor or a staff account is created without one (a password sent is still stored, and works if the option goes back to `both`); `change-password` answers 422 for an account with no password. `forgot-password` and `reset-password` still exist on the client door for an admin account with a password; they set a password that only a `password` or `both` project can use.
- Timing: as for the client door, a known and an unknown address answer with the same status, body and headers, and the code is queued so the answer does not wait for the SMS or mail; the one difference left is a few database writes (a known address stores a code row, an unknown one only counts the send), a matter of milliseconds.

## Phone numbers of other countries

Option `phone-countries` (`VERIFICATION_PHONE_COUNTRIES`, a list of country codes). The default `966` answers exactly as before: every form of a Saudi number is accepted, stored as `966` plus nine digits, and rows made earlier match.

- **One stored form:** `<country code><national number>`, digits only (`971501234567`). The same local number under two country codes is two numbers, so two accounts; one number written two ways (`+971 50 123 4567`, `00971501234567`, `971501234567`, `0501234567` with its code) is one. `users.phone` stays unique, no migration.
- **The country of a number:** a number that starts with an accepted country code and is a mobile number of that country carries it (longest code first). A country code sent beside it (`phone_code`) must be an accepted one and the number must be its own, otherwise 422. A number typed with no country code is read as the **first** country of the list. Apps that keep the code in a separate field send it as `phone_code` beside `login` on every call that takes a login (`register`, `login`, `verify`, `resend-code`, `forgot-password`, `login-code`, `login-code/verify`, the admin code routes); without it a local number is the first country's.
- **One generic refusal:** a number outside the list, a number that is not a mobile number of its country and a code that does not fit the number all answer 422 with the same message (`The :attribute must be a valid mobile number.`); nothing says which countries are accepted.
- **The rules** are in `config/verification.php` (`phone.rules`); a country with no rule is refused even when listed (the plan check refuses a code outside these eight, and `check:production` names a listed code that has no rule). National mobile numbers, without the trunk 0, one leading 0 is dropped:

| Country | Code | National mobile number | Written from |
|---|---|---|---|
| Saudi Arabia | 966 | 9 digits, `5` then 8 digits (`5XXXXXXXX`) | the kit's rule since the start |
| United Arab Emirates | 971 | 9 digits, `50`, `52`, `54`, `55`, `56` or `58` then 7 digits | public numbering plan |
| Kuwait | 965 | 8 digits starting `5`, `6` or `9` | public numbering plan |
| Bahrain | 973 | 8 digits starting `3` or `6` | public numbering plan |
| Qatar | 974 | 8 digits starting `3`, `5`, `6` or `7` | public numbering plan |
| Oman | 968 | 8 digits starting `7` or `9` | public numbering plan |
| Egypt | 20 | 10 digits, `10`, `11`, `12` or `15` then 8 digits (`1[0125]XXXXXXXX`) | public numbering plan |
| Jordan | 962 | 9 digits, `77`, `78` or `79` then 7 digits | public numbering plan |

  Only the Saudi rule has run in a real project. The others were written from the public numbering plans and were not checked against a regulator or a carrier: check a country before launching there. A project can replace the rules (for example from its own country table) with `Modules\Verification\Support\PhoneRules::resolveUsing(fn () => ['212' => '/^6\d{8}$/'])` in a provider.
- **The geo module is not read.** Identity works without it; the geo countries table has a `phone_code` and a `phone_length` but no mobile prefixes, so it cannot tell a mobile number from another. With geo installed, `profile` still shows the country of the number's `phone_code`.
- **Texts and codes reach other countries only with a provider that does.** Taqnyat, the only SMS provider the kit ships, is a Saudi provider whose sender name is registered with CST. The kit does not know whether it delivers to other countries (it was only ever run against `Http::fake`): before codes go to a country other than Saudi Arabia, check with Taqnyat or add a driver that does (`config/sms.php`). The plan check warns (`W_PHONE_COUNTRIES_TAQNYAT`) and `check:production` warns for any other country with the `taqnyat` driver. A project that cannot get codes to a country should not list it: sign-up there would send nothing.
- **Removing a country later** locks out the accounts made with it (their numbers are no longer valid at sign-in). Adding one is safe.
- **Not done:** per-country sender names or templates, and a phone-length check from geo. `providers` strips `sms.default_country_code` from a stored phone when it shows a member's national number: it assumes Saudi numbers.

## Extra user types

`IDENTITY_USER_TYPES=driver:self,courier:admin,manager:staff` (install: `--option identity.user-types=...`). The default `none` changes nothing.

| Kind | Who creates the account | Signs in at | Can use |
|---|---|---|---|
| `name:self` | The person, in the app (`registration=closed` still applies) | `/api/v1/<name>/auth/*` | `<name>.*` routes, notifications, `client.upload`, `client.consent.*` |
| `name:admin` | An admin: `/api/v1/admin/<name>-accounts` | `/api/v1/<name>/auth/*` (no `register`) | the same |
| `name:staff` | An admin: `/api/v1/admin/<name>-accounts`, with a role | `/api/v1/admin/auth/login` | `admin.*` routes under `rbac.auto`, by permission |

- `admin` and `staff` types need the admin module. Names are lowercase letters and dashes; built-in types and route names (`client`, `admin`, `user`, `provider`, ...) are refused.
- Sign-in by phone or email, codes and attempt limits follow the options above for every type. A staff account needs an email.
- **One email or phone is one account.** A person cannot be both a client and a driver with the same address.
- The type is set by the server from the route, never from a request field. The api guard (`App\Support\Auth\TypeAccess`) refuses the wrong type on every route of every module: 403 `wrong_user_type`. Built-in types are refused only on the extra types' own routes (so a supervisor's token still works on client routes, as before).
- Your own endpoints for a type: `routes/api/v1/shared/<name>.php`, with `->prefix('<name>/...')`, names starting `<name>.` and `->middleware(['auth:api', 'active'])`. To open an existing route to a type, add its name to `config/identity.php` `type_routes`.
- After adding a type to a project already made: set the env, `php artisan optimize:clear`, `php artisan permissions:sync`. Removing a type leaves its accounts with no access.
- Not done for you: per-type fields and business rules, Postman entries, notification audiences (an extra staff type gets no admin notification), and anything outside the api guard (web routes, broadcasting channels).
- A user type is who signs in. A business that sells through the app (its own services, money, members) is the `providers` module, not a user type.

## Codes, tokens and contact changes

Env settings with safe defaults, not install options.

- **One-time codes** (Verification package, `config/verification.php`): 6 digits (`VERIFICATION_CODE_LENGTH`, never fewer than 6), valid 10 minutes (`VERIFICATION_EXPIRES_MINUTES`), 3 wrong tries kill the code (`VERIFICATION_MAX_ATTEMPTS`). Stored as a keyed hash. One live code per address: a new send ends the older ones. Resend always sends a new code. Sends are capped per address at 3 per 10 minutes and 10 per day, and per IP at 20 per hour (`VERIFICATION_SENDS_PER_10_MINUTES`, `VERIFICATION_SENDS_PER_DAY`, `VERIFICATION_SENDS_PER_IP_HOUR`; 0 turns one off); a capped call answers 429 with `Retry-After`. `VERIFICATION_FIXED_CODE` (local and tests) is ignored in production.
- **Forgot password for an unknown address** answers like a known one (a token, the same message) and sends nothing, so it neither reveals accounts nor pays for SMS to strangers. It still counts against the caps.
- **Addresses have one stored form:** a phone is `9665XXXXXXXX` (any of `05...`, `5...`, `+966...`, `00966...` is accepted; numbers outside the accepted countries are refused with 422, see [Phone numbers of other countries](#phone-numbers-of-other-countries)), an email is lowercased and trimmed. Sign-up, sign-in, forgot password and contact change all use it, so two forms of one number are one account.
- **Tokens:** access tokens live 60 minutes (`JWT_TTL`). `auth/refresh` accepts an expired token for 60 days from sign-in (`JWT_REFRESH_TTL`, in minutes; not sliding, so 60 days is also the longest session); the old token keeps working 30 seconds after a refresh (`JWT_BLACKLIST_GRACE_PERIOD`) for parallel requests. Refresh and logout check that the account is active.
- **Revocation:** `users.token_version` goes up when the password, email, phone, role or user type changes, or when the account is blocked or banned. Every token issued before then answers 401, refresh included. This includes the token of the person who made the change (an admin who changes their own password signs in again).
- **Email or phone change:** `PUT /profile` refuses `email`, `phone` and `phone_code` (422). `POST /profile/contact {type: email|phone, value}` sends a code to the new address and returns a `token`. `POST /profile/contact/confirm {token, code}` applies the change, marks it verified, ends the older tokens, returns a new token (the login payload) and tells the old address. A code is valid only for the account that asked.

## Who holds a permission (admin inboxes)

`App\Support\Auth\PermissionHolders::for('admin.approvals.index')` returns the active staff who hold a permission through an active role or directly. The name is the permission's `route_name` (what `rbac.auto` checks); a name no permission has throws `InvalidArgumentException`, so a typo fails loudly. Super admins pass every check but hold no rows, so they are left out; `for($name, true)` adds them (a project option decides, so one inbox does not reach every super admin). Inactive, banned and deleted accounts are never returned.

## Taqnyat SMS driver

Set `SMS_DRIVER=taqnyat`, `TAQNYAT_API_KEY` and `TAQNYAT_SENDER` (the sender name must be registered with CST; CST also wants registered templates, so keep the code texts in the lang files and register them before launch). Credentials come from env only. Every driver receives one international number, `+<country><number>`, built by `SmsSender` (`PhoneNumber::international`): from the user's `phone_code` plus the stored number (registration, resend and forgot-password pass it), else `SMS_DEFAULT_COUNTRY_CODE` (default `966`). Numbers written with `+` or `00` keep their own code, and digits that already start with the code and have a plausible length (identity stores `+966512345678` as `966512345678`) never get it twice. `sms:test 01012345678 --phone-code=20` does the same by hand. A refusal by Taqnyat (4xx) is recorded as a failed delivery with its status and code, never its body; a network error and HTTP 429 or 5xx throw so a queued job can retry (the code request is queued, so the client is still answered; run inline, the verification layer answers a generic 422); missing credentials throw `SmsDriverUnavailable`.

**Verified with `Http::fake` only (`TaqnyatSmsDriverTest`). No live key was available, so it has never run against the real API.** Before go-live run `php artisan sms:test 05XXXXXXXX` once with the real key. Quiet hours (no marketing 8pm to 8am) and the `-AD` marketing sender are not handled here: OTP is transactional, and a marketing layer would own those rules. Another provider (Unifonic, 4jawaly) is one more driver class listed in `config/sms.php`.

## Projects made before this move

- Add `requiresIdentity()` to `tests/TestCase.php` (copy it from the kit template, like `requiresAdmin()`). Module tests now call it, and adding module versions from this point needs the new `TestCase`.
- The provider is now `IdentityServiceProvider` and the helper file is `app/Helpers/identity.php`. An old project keeps `AccountsServiceProvider` and works the same.
- A project that had `rate-limit` installed keeps it working but cannot update it. Drop it and use `identity.login-limit`.
- `users.phone` is now unique. Clean duplicate phones before running the new migration, which errors on duplicates.
- 0.6.0 (codes, tokens, contact change) is for new projects. A project already built is not upgraded: its phones may be stored in other forms, and its apps change email and phone through `PUT /profile`.
- Delete the sample accounts (`admin@info.com` and the others) before going live. They are seeded only in local and testing, and `check:production` fails if they exist.
