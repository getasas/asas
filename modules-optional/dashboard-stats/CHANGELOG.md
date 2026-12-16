# Changelog

## 0.2.0

Arabic and English messages (2026-12-14). Council: `docs/pieces/council/2026-12-13-arabic-text.md`. New projects only.

- Every message of the module has its Arabic line in `lang/ar.json` (6 lines), loaded by `ModuleServiceProvider`. The English sentence stays the key; the language comes from `Accept-Language`, then `APP_LOCALE`.
- Field names in validation errors: `PeriodRequest::attributes()` (from date, to date, group by, series).
- No English text changed.
- Tests: new `StatsArabicTest` (1). Written, not run.

## 0.1.0

- First version. A metric registry fed by links (`links/identity`, `links/providers`, `links/bookings`, `links/ledger`, each copied in only when both modules are installed); admin API `GET /api/v1/admin/stats` (counts, breakdowns) and `/stats/money` (its own permission); provider API `GET /api/v1/provider/{provider}/stats` (every member, staff included) and `/stats/money` (owner and manager, ability `earnings.view`); period in whole days of the project timezone (`from`, `to`, `group=day|month`, `series=1`), series zero-filled; options `cache-ttl` and `max-days`. Money comes only from ledger lines, live, never cached. No tables, no migrations.
