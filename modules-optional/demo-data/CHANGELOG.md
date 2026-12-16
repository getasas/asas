# Changelog

## 0.1.2

Migration file re-dated into the past, same order among all modules: `2026_12_16_001200` (create_demo_records_table, was `2027_01_07_000100`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

## 0.1.1

New project layout: `.docs/` is now committed, so the demo logins move to `.docs/private/demo-logins.md`, which git ignores (the folder is made when missing; `storage/app/demo-logins.md` stays the fallback). New projects only.

## 0.1.0

First release.

- Table `demo_records` (migration `2027_01_07_000100`): every demo row, by morph alias and id, so it can be removed.
- Seeds on `migrate --seed` only when `APP_ENV=local` and option `seed` is `on` (env `DEMO_DATA_SEED`); `Demo::seed()` refuses outside local and testing. Seeding again does nothing.
- One random password for every demo account (`<key>@demo.test`), printed once and written to `.docs/demo-logins.md` (or `storage/app/demo-logins.md`).
- While seeding, notifications, mail and queued jobs are faked and bookings are made at the venue: no message leaves, no gateway is called, no money row is written.
- Links for identity, providers, categories, bookings, offers, reviews, chat, subscriptions, addresses and static-pages, each using the module's own services and options.
- `demo:purge` (newest first, one transaction, names a row that something else still needs) and `demo:reset`.
- Production check `demo-data`: fails while a marked row or a `@demo.test` account exists.
