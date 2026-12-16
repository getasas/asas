# demo-data

Demo data so a new project can be tried at once: sign in as a demo customer or provider and see providers, services,
bookings, offers, reviews and a chat. **Local only.** Not in any preset: you pick the module.

## What it seeds

Only for the modules the project has (each one is a link, copied in when both modules are installed):

| Module | Demo rows |
|---|---|
| identity | 3 customers (سارة العتيبي, فهد القحطاني, نورة الشمري), and a demo admin only when there is no admin |
| providers | 4 providers (Riyadh barber, Jeddah car wash, Dammam dental clinic approved; Khobar home cleaning waiting for the admin); with `providers.members=team` the Riyadh one has a manager and a staff member |
| categories | 4 categories (grooming, car care, dental, home cleaning) |
| bookings | 3 services, weekly hours (Friday 16:00 to 22:00) and a day off per approved provider; 11 bookings: completed, no-show, accepted, requested, cancelled, rejected |
| offers | 1 approved, 1 waiting (both live with `offers.approval=off`) |
| reviews | reviews of the completed bookings, one with the provider's reply (per criterion with `reviews.criteria=multi`) |
| chat | 3 messages on an accepted booking |
| subscriptions | 3 plans (basic with a 14-day trial, pro monthly, pro yearly), no subscriber |
| addresses | 1 address per customer (Riyadh, Jeddah, Dammam) |
| static-pages | about-us, privacy policy and 3 FAQs, only when the project has none |

Names are Arabic and English, places Saudi. Every account is `<key>@demo.test` with one random password, printed once
and written to `.docs/private/demo-logins.md` (git-ignored, never committed). The identity sample admin approves the demo providers
and offers; its password is not changed.

**No money moves.** Bookings are made at the venue even when `bookings.payment=online`: no payment, ledger, commission or
invoice row exists, so every demo booking is unpaid. Notifications, mail and queued jobs are faked while seeding.

## Option

| Option | Values | Default | Env |
|---|---|---|---|
| `demo-data.seed` | `on`, `off` | `on` | `DEMO_DATA_SEED` |

`on`: `php artisan migrate --seed` (or `db:seed`) adds the demo data when `APP_ENV=local`. `off`: only
`php artisan demo:reset` does. Outside `local` (and `testing`, for tests) it never seeds, whatever the option says.

## Commands

- `php artisan demo:purge`: removes every marked row, newest first, in one transaction. If a real row still points at a
  demo row (a real booking with a demo provider), nothing is deleted and that row is named. Works in any environment.
- `php artisan demo:reset`: purge, then seed again with a new password (local and testing only).

Seeding again does nothing while demo rows exist.

## Safety

- Every row is marked in `demo_records` (morph alias and id); purge deletes only marked rows, plus what the database
  deletes with them: rows that belong to a demo record (a demo provider's services, hours, offers and members, a demo
  account's devices and addresses), even when someone added them later. A real booking, payment or review that points
  at demo data stops the purge.
- `php artisan check:production` fails while a marked row or a `@demo.test` account exists. Set `DEMO_DATA_SEED=off` on
  every server.
- Tests call `Demo::seed()` themselves; `db:seed` never seeds demo data in testing.

## The project's own demo rows

A feature the project builds itself adds its demo rows the same way: a class implementing
`Modules\DemoData\Contracts\DemoLink` (in `app/Demo/`, for example), listed in `config/demo-data.php` under `links`.
It runs after the module links, so `$demo->users`, `$demo->providers`, `$demo->services` and `$demo->bookings` are
there to build on. Make rows through the app's own services, call `$demo->mark($model)` on every row (and on rows those
services make that have no foreign key back to a marked row), and `$demo->account(...)` for a new demo login. Never
write money rows directly.
