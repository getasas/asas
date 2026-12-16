# dashboard-stats

Numbers for dashboards: cards and a series by day or month over a date range, for the platform admin and for each provider's own dashboard. It draws nothing (no charts), exports no files and tracks no visitors.

Version 0.1.0. Needs `admin`. It works with whatever else is installed: each module that has a link here contributes its metrics; the rest is left out, never an error. No tables, no migrations.

## How it is built

`dashboard-stats` owns a `MetricRegistry`. A source module (bookings, ledger...) does **not** know this module exists: the link for it lives here, in `links/<module>/`, and the kit copies it in only when both modules are installed (at install or later, whichever comes second). The provider calls `register()` of each link class that exists.

| Link | Metrics |
|---|---|
| identity | `identity.users_total`, `identity.users_new` (admin) |
| providers | `providers.active`, `providers.pending`, `providers.new` (admin); `providers.earned` (in the period), `providers.earnings_balance`, `providers.owes_balance`, `providers.net_balance` (provider, money) |
| bookings | `bookings.<scope>.created`, `.by_status`, `.today`, `.upcoming` for `admin` (all providers) and `provider` (one provider) |
| ledger | `ledger.gross_sales`, `ledger.refunds`, `ledger.commission`, `ledger.sales`, `ledger.vat` (admin, money) |

### A metric

`Modules\DashboardStats\Metric(key, label[ar,en], scope, type, value, rows?)`

- `scope`: `admin` or `provider`. `type`: `count` (integer), `money` (minor units in the project currency, from the ledger only) or `breakdown` (a map such as bookings by status; no series).
- `value`: `Closure(Context): int|array` for the period. `Context` holds the `Period` and, for the provider scope, the provider model.
- `rows` (optional): `Closure(Context): iterable<[UTC time, int]>`, one pair per event; the series by local day or month is built from it, zero-filled. Without `rows` a metric has no series.
- A metric that throws is reported and left out of the response; one broken source never breaks the dashboard.

### Adding a number for another module

Write `links/<module>/src/Links/<Studly>Link.php` (a class with `static register(MetricRegistry $registry)`), add it to the list in `DashboardStatsServiceProvider::boot()`, and give it a test in `links/<module>/tests/` that seeds data through the source module's own helpers, so a change in that module's tables breaks a test. Read money only through `LedgerStats`.

## API

All numbers are read-only GETs with the same query: `from` and `to` (`Y-m-d`, whole days in the project timezone; default the last 30 days), `group=day|month` (default day), `series=1` to add the series.

| Route | Who | What |
|---|---|---|
| `GET /api/v1/admin/stats` | permission `admin.stats.index` | counts and breakdowns |
| `GET /api/v1/admin/stats/money` | permission `admin.stats.money` | money; empty without the ledger link |
| `GET /api/v1/provider/{provider}/stats` | any member of that provider (`work.stats`, so staff too) | the provider's own counts; routes exist only with providers |
| `GET /api/v1/provider/{provider}/stats/money` | owner and manager (`earnings.view`) | the provider's own money |

Money is a separate route and permission, so who sees it is set by the permission, not by an `if` in a controller. A non-member of the provider in the URL gets 404 (`provider.can`).

Response: `data.currency`, `from`, `to`, `group`, `timezone`, and `metrics`: a list of `{key, label{ar,en}, type, value, series?}`; a money value is `{minor, amount}`.

Errors: `from` after `to`, a range longer than `max-days`, a bad date or group answer 422.

## Rules the numbers follow

- **Period.** Whole days in `STATS_TIMEZONE` (default `Asia/Riyadh`), as the half-open interval `[from 00:00, to + 1 day 00:00)` converted to UTC. Buckets are made in PHP, not in SQL (sqlite and MySQL differ), so a day or month always matches the project's wall clock. A series holds one point per day (or month) of the range, zeros included.
- **Money is the ledger's.** `LedgerStats` sums ledger lines whose entry `created_at` is in the period, by account type and entry kind, read only. A refund counts in the period it was **posted**, not the sale's period. A reversal carries the opposite lines, so it nets. `gross_sales` is what customers paid (receivable debited by `payment.paid`, `payment.paid_split`, `payment.paid_commission`); `refunds` is receivable credited by `payment.refunded`. Without the payments module nothing posts those kinds and the numbers read 0.
- **No cache for money.** Counts are cached for `cache-ttl` seconds under a key that holds scope, provider, range and group; money metrics never are. Tests set the TTL to 0.
- **Provider numbers are the provider's own.** Provider metrics read the URL's provider (checked for membership on every request), and provider money goes through the providers module's own `ProviderMoney` and money seam.

## Options

| Option | Env | Default | |
|---|---|---|---|
| `dashboard-stats.cache-ttl` | `STATS_CACHE_TTL` | `60` | seconds a non-money number is cached, 0 = never |
| `dashboard-stats.max-days` | `STATS_MAX_DAYS` | `366` | longest range of one request |

`STATS_TIMEZONE` (default `Asia/Riyadh`) is not an option: set it in `.env` if the project is elsewhere.

## Limits (0.1.0)

No week grouping and no comparison with the previous period. No new index on the ledger: a very large journal may need one on `ledger_entries.created_at` (add it when a measured query is slow). The series loads one row per event for the range (366 days at most). `ledger.sales` and the platform's own sales exist only with payments. The old `/api/v1/admin/dashboard` of the admin module is untouched. Orders, ratings, subscriptions and other modules get their numbers when someone writes their link.

## Tests

In a project with the module installed (the link tests exist only for the links that were applied):

```powershell
php artisan test modules/DashboardStats/tests
```

`PeriodTest` is the date maths; `StatsApiTest` checks permissions, shape, series, validation, a broken metric and the cache with test-only metrics; each `*LinkTest` seeds data through the source module's own API and checks the numbers (the ledger test posts entries with the kinds payments uses and checks gross sales, refunds, commission, VAT, reversal netting and the period boundaries). `ProvidersLinkTest` skips (a skip is not a pass) when the project has payments and the provider has no gateway destination row yet, because then the provider's ledger owner does not exist.

Not covered: MySQL (the SQL is plain sums and joins, but it was not run there), a large journal.
