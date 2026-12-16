---
name: laravel-verification
description: "What to check before saying a Laravel change is done: format, targeted tests, routes and permissions, migrations, docs and Postman sync, and an honest report. Use before every handoff, commit of a finished piece, or 'done' claim; the full-suite phase is for pre-delivery."
---

# Laravel Verification

"Done" means checked, not written. Run the phases that apply, in order, from `backend/`. Report only what you actually ran.

## Every finished piece (fast)

1. **Diff review.** `git diff` (and staged): no debug code (`dd`, `dump`, `ray`, `Log::debug` leftovers), no commented-out code, no unrelated edits, no secrets, no `.env` changes, no unused imports or classes nothing calls.
2. **Format.** `vendor/bin/pint <changed files>`.
3. **Targeted tests.** `php artisan test --filter=<Module>` for the code you touched, plus any existing test that covers the same routes or service. Failures are reported, never hidden.
4. **Routes and permissions** (if routes changed): `php artisan route:list --name=<prefix>`; every admin route has a name; with the `admin` module (see `.docs/kit/kit.profile.json`), `php artisan permissions:sync` run and deny-by-default confirmed by a 403 test.
5. **Envelope and layering.** Responses use `json()` with `{status, message, data}`; controllers are thin; services return data not responses; side effects (notifications, jobs, events, third-party calls) run after commit; `declare(strict_types=1)` on new files.
6. **Security quick pass** (`laravel-security` section 9) for anything touching auth, input, files, money.
7. **Docs and API sync.** `.docs/current-status.md` updated; a decision record if a decision was taken; Postman collection updated for any endpoint change; the module's doc updated if behaviour users or the frontend rely on changed.

## Is it really wired?

Code that exists but is never reached is the usual false "done". For each thing you added, find the line that connects it:

| You added | Prove |
|---|---|
| Event | a listener is registered, and the event is dispatched (after commit) |
| Job or notification | something dispatches it; a worker runs that queue |
| Command that must repeat | it is in the schedule list in `bootstrap/app.php`; `php artisan schedule:list` shows it |
| Permission or admin route | the route has a name, sits under `rbac.auto`, `permissions:sync` ran, a user without it gets 403 |
| Middleware or policy | it is attached to the route or group; the check is actually called |
| Module hook | registered in the provider's `boot()` (`UserRelations`, `AccountEraser`, `ProductionChecks`) |
| Setting or feature flag | code reads it, and `.env.example` lists the key |
| Request field | it is in the rules, saved, and returned by the Resource where expected |

## Database changes

- New migration, never an edit to a shipped one. Has a working `down()`, sensible indexes and foreign keys, defaults for existing rows.
- `php artisan migrate --pretend` to read the SQL; migrate on a throwaway database or sqlite, not a shared one, unless the user approved.
- Seeders are idempotent (re-running does not duplicate rows).

## Before delivery (full)

Only before delivery or when the user asks:

```bash
composer validate
vendor/bin/pint --test
php artisan test            # full suite, sqlite in memory
composer audit
php artisan route:list      # no unnamed admin routes
```

Add static analysis (`vendor/bin/phpstan analyse`) if the project has it configured. Then check queue and scheduler wiring (`php artisan schedule:list`, `php artisan queue:failed`) if jobs were added, and that `.env.example` lists every new variable with a blank or safe value.

## Report (end of every task)

- **Changed:** files and behaviour in plain words.
- **Verified:** exact commands run and their result (counts of passed/failed).
- **Not verified:** what was skipped and why (full suite not run, no database for migration, provider not reachable).
- **Commits:** list. Do not push; the user ships.

If any check failed or was skipped, say so first, not last. A failure you cannot fix is a finding, not something to work around.

---

_Based on `laravel-verification` by Affaan Mustafa (MIT, https://github.com/affaan-m/ECC), rewritten for this kit. Licence texts: Asas, `THIRD-PARTY-NOTICES.md`._
