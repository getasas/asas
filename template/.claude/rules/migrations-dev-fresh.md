---
description: Migration stance; the default is editable-until-shared, the team lead can change it here
paths:
  - "backend/database/migrations/**"
  - "backend/modules/**/migrations/**"
---

# Migrations

**DEFAULT STANCE (the team lead can change this):** while the project is in early development and no shared database holds data worth keeping, an unmerged migration may be edited and the database rebuilt with `migrate:fresh --seed`. Once any shared environment (staging, production) has run a migration, switch to additive only and record the switch date in `.docs/decisions/`.

## Always

- Every migration has a working `down()`.
- Name long composite indexes explicitly (MySQL limit: 64 characters).
- Date files with the day written so order is preserved.

## Additive mode (after the first shared deploy)

- Every schema change is a new migration: `create_{table}_table`, `add_{column}_to_{table}_table`, `change_...`, `drop_...`.
- Never edit a migration already merged or run on a shared environment.
- Deploys run `php artisan migrate --force` only.

## Resets

`migrate:fresh`, `refresh`, `reset`, `rollback` and `db:wipe` need explicit user permission for a named database the user confirms is disposable. "Continue" or "fix" is not permission. Test databases rebuilt by the test framework are exempt.
