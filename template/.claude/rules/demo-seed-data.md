---
description: Every module ships factories and demo data with realistic, coherent rows; demo data is local only and removable
paths:
  - "backend/database/seeders/**"
  - "backend/database/factories/**"
  - "backend/modules/**/seeders/**"
  - "backend/modules/**/factories/**"
  - "backend/modules/DemoData/**"
  - "backend/app/Demo/**"
  - "backend/config/demo-data.php"
---

# Demo seed data

Ship demo data in the same slice as the module, not later.

1. A factory per model: realistic `definition()` and useful states (active, suspended, archived, pending).
2. Demo rows are local only. They never reach a shared server: seed them only when `APP_ENV=local`, and make the production check (`ProductionChecks::add`) fail while they exist.
3. **With the `demo-data` module** (`backend/modules/DemoData`): add the slice's demo rows as a class implementing `Modules\DemoData\Contracts\DemoLink` (in `app/Demo/`), listed in `config/demo-data.php` under `links`. It runs after the module links and can build on `$demo->users`, `$demo->providers`, `$demo->services`, `$demo->bookings`. Call `$demo->mark($model)` on every row you create (and on rows a service creates with no foreign key back to a marked row), so `demo:purge` removes them; new logins go through `$demo->account(...)` (shared random password, `@demo.test`). Check with `php artisan demo:reset`.
4. **Without it:** a demo seeder `database/seeders/Demo/{Module}DemoSeeder.php`, called from `DatabaseSeeder` in order (reference data, owners, dependents), that returns early unless `app()->environment('local')`.
5. Demo logins per role and status are documented (the demo-data module writes them to `.docs/private/demo-logins.md`). Never a fixed password on a server, never a login bypass that could reach production.
6. Enough rows to exercise lists, filters, pagination and relations; not one token row.
7. Seeding twice is safe: reference rows use `updateOrCreate` or `firstOrCreate` on natural keys; demo rows are skipped while they exist.
8. One smoke test: seeding succeeds and key counts and relations hold.

## Quality

- Domain-realistic names and values in every supported locale. No lorem, no joke names, no random company spam.
- Coherent relations that respect foreign keys, ownership and statuses.
- Cover each state the product gates on (for example free and paid, active and expired) and past, present and future dates.
- Prefer factories and application services over raw `DB::table` inserts. Never write money rows (payments, ledger, commission, invoices) directly: use the real services with the stub gateway, or leave the demo unpaid and say so.
- Never seed secrets or real personal data.
