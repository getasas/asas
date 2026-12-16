---
name: laravel-security
description: "Security rules for this Laravel API: authentication, deny-by-default RBAC, ownership checks, validation, mass assignment, injection, file uploads, secrets, rate limits and OWASP-style review. Use when adding or reviewing anything that touches auth, permissions, user input, uploads, tokens, money, config or dependencies, and before delivery."
---

# Laravel Security (API-only)

One checklist, no alternatives. Where this kit already provides the mechanism (RBAC middleware, `ApiMasterRequest`, envelope), use it; do not build a second one.

## 1. Authorization (the most common real breach)

- Which mechanisms exist depends on the installed modules (`modules` in `.docs/kit/kit.profile.json`): `auth:api` and `active` come from `identity`; `rbac.auto`, `config/rbac.php` and `permissions:sync` from `admin`. Without `admin` there are no admin routes: apply the ownership and policy checks below and skip the RBAC lines. Never hand-build a second RBAC.
- Admin routes live behind `auth:api`, `active` and `rbac.auto`. Permission = the **route name**; no name, no access (deny by default). Every new admin route needs a name, then `php artisan permissions:sync`. Only routes listed in `config/rbac.php` `exempt` skip the check.
- RBAC says *what kind* of action; it does not say *whose record*. For client/user-owned data always scope by owner: `$request->user()->orders()->findOrFail($id)`, never `Order::findOrFail($id)` on a user route. This is the IDOR check: for every `{model}` binding ask "can user A reach user B's row?".
- Never trust a role, `user_type`, `is_active`, balance or price sent by the client. Pin the user type on the route group, not on a header.
- Super-admin bypass stays in one place (the RBAC middleware). Do not add `if ($user->is_super)` in services.

## 2. Authentication and tokens

- Tokens are JWT (`auth:api`). Set a TTL, invalidate on logout and on password change, return a fresh token after a password change.
- Login, OTP send/verify, password reset and registration are throttled with their own key (`throttle:5,1,login`). OTP codes are random, hashed or short-lived, single-use and attempt-limited.
- Login answers identically for unknown account and wrong credential (no account enumeration). Use `Hash::check`, never `==`.
- Passwords: `Password::min(8)->letters()->numbers()` at least; hashed through the model cast or `Hash::make`, never stored or logged in clear. `BCRYPT_ROUNDS` 12+.
- Compare secrets with `hash_equals`. Generate tokens with `Str::random(40+)` or `random_bytes`, never `rand`, `uniqid`, `md5`.

- **Never return a code to the caller.** An OTP, reset code or magic link goes only to the email or phone, never into a response, a log or an error message, debug mode included.
- **A token handed to the caller proves nothing.** Before changing a password, email or phone, require that the code was confirmed, and that it was sent to the very address now being acted on (never trust an address from the second request).

## 3. Input and mass assignment

- Validate in a FormRequest (`ApiMasterRequest`); controllers use `$request->validated()` only, never `$request->all()`.
- Every string has a `max`; every `id`/FK uses `exists:` scoped to what the caller may reference; enums use `Rule::enum`; sort and filter columns come from a whitelist (the model's `$searchableFields` for search and filters, `$sortableFields` for sort, falling back to `$searchableFields`), never straight from the query string; `toggle()` flips only the service's `$toggleable` columns.
- Mass assignment: prefer an explicit `$fillable`. If a model uses `$guarded = []` (the kit's CRUD models do), the **request rules are the only gate**: the rules must not let `user_type`, `role_id`, `is_active`, `is_super`, `balance` or ownership columns through. Never `fill($request->all())`.
- Write columns by name for sensitive models (`User`, wallet, roles).

## 4. Injection

- Eloquent or bound parameters only. `DB::raw`, `whereRaw`, `orderByRaw`, `selectRaw` must take `?` bindings; no string interpolation of input. Never `orderBy($request->sort)` without a whitelist.
- No `eval`, `unserialize` on input, `exec`/`shell_exec`/`Process` with user data (use argument arrays, never a built string).
- Outbound HTTP to a user-supplied URL is SSRF: allowlist hosts, block private ranges, set timeouts.
- Redirects: never `redirect($request->input('url'))` without a host allowlist.

## 5. Output and data exposure

- Return API Resources, never raw models. Secrets live in `$hidden` (`password`, `remember_token`, OTP, tokens, provider keys).
- Errors: `APP_DEBUG=false` outside local; no stack traces, SQL or file paths in responses; one generic message for server errors, details only in logs.
- Do not log passwords, tokens, OTPs, full card data or full request bodies. Mask PII in logs.
- Encrypted casts (`encrypted`) for stored third-party secrets and sensitive personal data.

## 6. Files and media

- Validate extension **and** MIME against an allowlist, set a max size and, for images, max dimensions. Use the kit's media module and its request rules; do not hand-roll uploads.
- Never use the client filename as a storage path. Store outside the web root; documents that need authorization are served through a controller or a short-lived signed URL, not `public/`.
- Zip or archive input: check entry names (zip-slip). SVG is HTML: refuse it or sanitize.

## 7. HTTP and platform

- CORS: explicit origins from config; never `*` with credentials.
- Trusted proxies are specific, not `*`. HTTPS only in production; HSTS and `X-Content-Type-Options: nosniff` set.
- Throttle every public endpoint; add a stricter named limiter for expensive or abusable ones (search, export, OTP, contact form).
- Idempotency key on money-moving POSTs (the kit has the middleware).
- Webhooks: verify the provider signature on the raw body and reject replays; never trust the payload's amount or status without re-checking.
- **The client never says "paid".** A paid status, amount or currency comes only from the gateway, confirmed server to server; a success redirect or an app callback changes nothing by itself.
- **No gateway or provider keys in code,** config defaults, tests, docs or the mobile app; only `env()` inside `config/`.
- Money, wallet and stock changes run in a DB transaction with a row lock (`lockForUpdate`) to stop races and double-spend.

## 8. Secrets and config

- Never read or print `.env`, keys or tokens; never commit them. `.env.example` has blanks only. `env()` only inside `config/`.
- `APP_KEY` and the JWT secret are set per environment and never shared between environments.
- Debug tools (Telescope, Horizon, Pulse, docs UIs) are gated or disabled in production.
- Dependencies: run `composer audit` before delivery; report each advisory with whether the vulnerable path is reachable.

## 9. Review procedure

1. List what changed: routes, requests, models, services, migrations, config.
2. For each new route: auth middleware? route name? permission synced? owner scoping? throttle?
3. For each new input: validated, bounded, whitelisted? Can it set a column it should not?
4. For each new output: Resource, no secrets?
5. For each outbound call, file, raw query, or money movement: sections 4, 6, 7.
6. Write tests for the failures: 401 unauthenticated, 403 without permission, 404 or 403 on another user's record, 422 on bad input, throttle 429 where it matters.
7. Report findings by severity with `file:line`. Say which checks were actually run (`composer audit`, targeted tests) and which were not.

Fix by editing the code that owns the rule, not by adding a parallel check beside it.

---

_Based on `laravel-security` by Affaan Mustafa (MIT, https://github.com/affaan-m/ECC) and `laravel-owasp-security` from the agent-skills collection by Asyraf Hussin (MIT, https://github.com/AsyrafHussin/agent-skills), rewritten for this kit. Licence texts: Asas, `THIRD-PARTY-NOTICES.md`._
