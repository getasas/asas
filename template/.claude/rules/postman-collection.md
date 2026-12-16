---
description: Trace the real Laravel contract before editing the Postman collection; keep it importable and in sync
paths:
  - "backend/routes/**"
  - "backend/app/Http/**"
  - "backend/modules/**/routes/**"
  - "backend/modules/**/Http/**"
  - ".docs/*.postman_collection.json"
---

# Postman collection

The collection is the one Postman file in the project `.docs/` folder (beside `backend/`) (`<project>.postman_collection.json`; `postman-collection.json` if the first generation failed), the interactive API contract. It is generated from the real routes: after a route change run, in `backend/`, `php artisan postman:generate`. Without `--output` it rewrites that one file (it stops with an error if several exist). `add-module` runs the same command, so there is never a second collection. A slice that adds or changes a route is not done until the collection is regenerated.

**Never hand-edit the collection: it is rewritten on every run.** Fixes the generator cannot know (bodies, flows, token-capture scripts, descriptions, names) go in `.docs/postman-overlay.json`, which the generator applies on every run:

```json
{ "requests": { "POST api/v1/client/auth/login": {
    "body": { "login": "a@b.sa", "password": "Password123!" },
    "event": [ { "listen": "test", "script": { "exec": ["pm.collectionVariables.set('token', pm.response.json().data.token);"] } } ],
    "description": "...", "name": "Sign in" } } }
```

The key is `METHOD uri` as `php artisan route:list` shows it (`api/v1/...`). `body` is an object (sent as JSON) or a full Postman body. A key that matches no route is reported on each run: update or remove it. After `add-module` or a route change, read the generator's warnings and check the overlay still fits. Do not add a second collection, manifest or export.

## Before every hand fix, trace the contract

1. Route, method, path, middleware and audience (never infer from names or stale docs).
2. FormRequest rules, including nested, conditional, enum and file rules.
3. Controller and service flow: account status, entitlement, lifecycle state, idempotency, side effects.
4. Resource shape and authorization scopes, so scripts capture IDs and tokens from the real response.
5. Related flows (for example send code, verify, token; create, update, archive); keep requests in lifecycle order.
6. Factories, seeders and config for valid sample values.

## Quality bar

- Complete, valid example bodies; bodyless actions stay bodyless.
- A `base_url` variable; every URL has raw, host and path.
- The right token per audience. Assert the `{status, message, data}` envelope.
- Capture IDs and tokens to variables. Never include secrets or real personal data.

## Verify

Parse the JSON, check every URL and raw body, check referenced variables exist, and compare coverage with `php artisan route:list`. Do not claim a live Postman run unless one happened.
