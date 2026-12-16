# exports

Admins download lists as Excel (XLSX) or CSV files. No PDF.

Needs `identity` and `admin`. Needs a **queue worker**, and the scheduler for the clean-up.

## What you get

- The users list, with the admin list's filters (`search`, `is_active`, `user_type`, `from`, `to`).
- The bookings list when `bookings` is installed (`status`, `provider_id`, `customer_id`, `from`, `to`).
- An inbox notification when a file is ready or has failed, when `notifications` is installed.

| Endpoint | What it does |
|---|---|
| `GET /api/v1/admin/exports/lists` | What this admin may export, with its filter names |
| `POST /api/v1/admin/exports` | `list`, `format` (`xlsx` default, or `csv`), `filters` |
| `GET /api/v1/admin/exports`, `/{id}` | Your exports and their status: `pending`, `processing`, `ready`, `failed`, `expired` |
| `POST /api/v1/admin/exports/{id}/link` | A download link and when it stops working |
| `GET /api/v1/exports/{id}/download?signature=...` | The file. No login |

An admin needs `admin.exports.store` **and** the permission of the list (`admin.users.index` for users). Both are checked when the export is asked for, again when the job runs and again at download. An admin sees only their own exports.

**The link is a password.** Anyone who has it can download the file until it expires (15 minutes, `EXPORTS_LINK_MINUTES`, at most 60). A wrong or expired signature answers 404. Make it when the admin clicks Download; do not store or send it.

## Make a list exportable

Write a class and register it in your service provider:

```php
if (class_exists(\Modules\Exports\Support\ExportLists::class)) {
    \Modules\Exports\Support\ExportLists::register(new OrdersExport);
}
```

A module that should work without exports keeps the class in a link folder of its own (`links/exports/src/...`), so it exists only when both are installed.

- **The list already has an admin endpoint:** extend `Support\AdminListExport` and name the controller action. The export calls it as the admin who asked, so the file has the rows the screen shows and no filter is written twice. The action must answer `meta.total` and `meta.last_page`, each row needs an `id`, and `tieBreakModel()` names the model when the endpoint's order can tie.
- **The list owns its query:** extend `Support\QueryExport` and return the filtered query. Rows are read by primary key, newest first, 500 at a time.
- Anything else: implement `Contracts\ExportList`.

`rules()` are the only filters accepted; an unknown one is refused (422). `columns()` gives each column a type, so a list never deals with cells: `Column::text`, `number`, `money($heading, $value, $decimals)` and `dateTime`. Wrap headings in `__()`.

Money is a decimal amount beside a currency column. A report of earnings or payouts comes from the ledger (`docs/MODULE-CONVENTIONS.md` section 4), not from the booking prices.

## Files

- Built by a queued job, written row by row. Kept on a private disk (`EXPORTS_DISK`), deleted after `keep-days` (1, 7 or 30) by `exports:prune`, scheduled hourly.
- At most `EXPORTS_MAX_ROWS` rows (10000). A bigger export is refused, never cut short.
- One export at a time per admin.
- Dates are written in `EXPORTS_TIMEZONE` (Asia/Riyadh).
- Arabic (`Accept-Language: ar` when asked): Arabic headings and a right-to-left sheet. A CSV starts with a UTF-8 BOM, so Excel reads Arabic.
- Text stays text in XLSX. In CSV, a value that could start a formula gets a leading apostrophe.
- Excel may still show a long phone number in a **CSV** as a number. Use XLSX when that matters.
- Personal data: requests and downloads are recorded by `audit` when installed, and deleting an account deletes that admin's files.

## Deploy

- Run a queue worker. Keep `EXPORTS_TIMEOUT` (80) below the connection's `retry_after` (90), or a long export is started twice.
- A worker on another server needs a shared `EXPORTS_DISK`.
- `APP_URL` must be the public address: the download link is built from it.
- PHP needs `ext-zip`.

## Later

- The bookings and users exports read the admin endpoints 100 rows a page. When a list outgrows that, its owner can give a query and switch to `QueryExport`.
