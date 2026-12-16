# Module: social-login

Sign in with Google and Apple in the mobile apps. The app sends the provider's ID token; the server checks it itself (signature against the provider's published keys, issuer, audience, expiry, nonce, verified email) and answers exactly like identity's own sign-in. No provider SDK on the server: `firebase/php-jwt` only.

- **Type:** package. Needs `identity` 0.7.1 or newer.
- **Tables:** `social_accounts` (which provider account belongs to which user) and `social_nonces`.
- **Without it:** no `auth/social` or `profile/social` route; nothing else changes.

## Options

| Key | Choices | Default | Env | What it does |
|---|---|---|---|---|
| `providers` | `google`, `apple`, `both` | `both` | `SOCIAL_LOGIN_PROVIDERS` | Which sign-ins the apps offer. A chosen provider with no client id answers `SOCIAL_PROVIDER_OFF`, and `check:production` warns about it (it does not stop a deploy). |
| `email-match` | `refuse`, `link` | `refuse` | `SOCIAL_LOGIN_EMAIL_MATCH` | A new Google or Apple account whose email already has an account. `refuse`: the person signs in the old way and links from the profile. `link`: joined automatically, only when the provider runs that mailbox (Apple, a Gmail address, a Workspace domain), the account verified the same email itself, and it is an active client. |
| `google-nonce` | `required`, `optional` | `required` | `SOCIAL_LOGIN_GOOGLE_NONCE` | `optional` is for a Google SDK that cannot pass a nonce. A nonce that is sent is still checked, and a token still works only once. Apple always needs one. |

## Env

| Env | What it is |
|---|---|
| `GOOGLE_CLIENT_IDS` | The OAuth client ids of the apps (iOS, Android, web), separated by commas. Tokens for any other `aud` are refused. |
| `APPLE_CLIENT_IDS` | The bundle ids (and Services ID), separated by commas. |
| `APPLE_TEAM_ID`, `APPLE_KEY_ID`, `APPLE_PRIVATE_KEY` | A "Sign in with Apple" key, used to revoke the sign-in when an account is deleted or unlinked (Apple asks this of apps with account deletion). The key is the `.p8` text on one line with `\n`, or a path to the file. Off until all three are set. |
| `SOCIAL_LOGIN_NONCE_TTL_SECONDS` | How long a nonce is good for (600). |

## Endpoints (`/api/v1/client`)

| Method and path | Who | Body | Answer |
|---|---|---|---|
| `POST auth/social/nonce` | anyone | | `nonce`, `expires_in` |
| `POST auth/social/{google\|apple}` | anyone | `id_token`, `nonce`, `name?`, `authorization_code?`, `device_id?`, `device_token?`, `device_type?` | identity's login payload with `token` |
| `GET profile/social` | signed in | | `items` (`provider`, `email`, `linked_at`, `last_used_at`, `can_unlink`), `available` |
| `POST profile/social/nonce` | signed in | | a nonce for linking, for this user only |
| `POST profile/social/{google\|apple}` | signed in | `id_token`, `nonce`, `password` (when the account has one), `authorization_code?` | the list |
| `DELETE profile/social/{google\|apple}` | signed in | | the list |

The public and the linking posts share identity's auth rate limit. Admin accounts never sign in this way.

## What the app does

1. Ask for a nonce.
2. Give it to the provider's SDK: Google takes the value, Apple takes its SHA-256 (hex).
3. Send the ID token and the nonce (the plain value). Apple gives the name only to the app and only the first time: send it as `name`. With the Apple key set, send `authorization_code` too.
4. After any failure start again at step 1: a nonce works once.

## Error codes (`data.error_code`)

| Code | Status | Meaning |
|---|---|---|
| `SOCIAL_PROVIDER_OFF` | 422 | not offered, or no client id |
| `SOCIAL_TOKEN_INVALID` | 422 | the token did not pass (the reason is logged, never the token) |
| `SOCIAL_NONCE_INVALID` | 422 | missing, expired, used, or not this server's |
| `SOCIAL_EMAIL_UNVERIFIED` | 422 | a new account needs a verified email |
| `SOCIAL_LINK_REQUIRED` | 409 | the email has an account: sign in to it and link |
| `SOCIAL_REGISTRATION_CLOSED` | 403 | identity's `registration` is closed |
| `SOCIAL_BANNED`, `SOCIAL_DEACTIVATED`, `SOCIAL_ACCOUNT_UNAVAILABLE`, `SOCIAL_ADMIN_PASSWORD` | 403 | this account may not sign in this way |
| `SOCIAL_LINKED_ELSEWHERE`, `SOCIAL_PROVIDER_ALREADY_LINKED` | 409 | linking |
| `SOCIAL_NOT_LINKED` | 404 | nothing to unlink |
| `SOCIAL_LAST_SIGN_IN` | 422 | unlinking would leave no way in |

## New accounts

A client with the provider's verified email, no password and no phone, also when identity's `signin` is `phone` (the person adds a phone later with `profile/contact`). The provider never overwrites a name, email or phone that is already there.

## Know before release

- **App Store guideline 4.8:** an iOS app that offers Google sign-in is expected to offer Sign in with Apple or another privacy-keeping choice. `providers=google` on iOS risks rejection.
- **Apple private relay:** register your sending domain with Apple, or mail to `@privaterelay.appleid.com` addresses is dropped.
- A password reset does not unlink anything.
- An account with no password can link another provider with only a signed-in session.
- A token and its nonce stolen together still work once, until the nonce is used.
- `google-nonce=required` breaks an app that sends a cached Google token.
- Not built: Apple's web flow for Android, and Apple's server-to-server notifications (a person who removes the app from their Apple ID keeps the link here).

## Tests

`tests/` covers the token checks, sign-in, linking and Arabic, with keys made during the run and faked provider endpoints. `Modules\SocialLogin\Testing\SocialLoginHelpers` signs test tokens. It has never run against the real Google or Apple.

