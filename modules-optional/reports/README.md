# Reports module (`kit/reports` 0.1.0)

**Content reports and blocking users.** A signed-in user reports a review, a chat message, another user or anything a project registers, and blocks people they do not want to hear from. An admin works through a queue of reports and decides each one. App stores require both reporting and blocking for an app with user content, which is why they ship together.

**This is not statistics.** The reports of a BRD that count bookings or export a spreadsheet are `dashboard-stats` and `exports`.

Depends on **identity**. The admin screens need the **admin** module. Optional links: **chat** and **reviews**.

## Install

```bash
asas add reports --project <project folder>   # or run it inside the project
```

Then `php artisan migrate` and `php artisan permissions:sync` (the admin routes `admin.reports.*` become permissions). Out of scope: a public appeal by the reported person, a ban or suspension (the admin module does that), notifications to the admin, a report on something that is not a model.

## What can be reported

A model is reportable when a **target** for it is registered: a class that implements `Modules\Reports\Contracts\ReportTarget` and is registered with `ReportTargets::register()`. The rule is in `docs/MODULE-CONVENTIONS.md` section 8; the target answers five things (`alias`, `find`, `visible`, `label`, `ownerId`).

| Target | Registered by |
|---|---|
| `user` | this module |
| `chat_message` | the chat link (`links/chat`) |
| `review` | the reviews link (`links/reviews`) |
| a project's own model | the project, in its own provider's `boot()` |

Two optional interfaces on the same class: `HidesContent` (`hide` and `restore`, the owner's own way to take the content out of sight) and `PresentsReportedContent` (`content`, what the admin reads). Without `HidesContent` a report can only be decided, and the admin sees `can_hide: false`.

A request names a target as `type` (the alias) and `id`. An unknown type, a missing item and an item the user may not see all answer the same `404`. A class name is never resolved. Reports of a type nobody registers any more stay in the queue, shown with their stored label and `registered: false`.

## The reasons

`spam`, `inappropriate`, `abusive`, `harassment`, `misleading`, `other`, with their English and Arabic labels. A project adds more in `config/reports.php` under `extra_reasons` (`code => ['en' => ..., 'ar' => ...]`). The list is `GET /client/reports/reasons`.

## Options

Both can be changed later (`reversible`); neither has legal weight.

| Option | Values | Env | Meaning |
|---|---|---|---|
| `auto-hide-after` | `off` (default), `3`, `5`, `10` | `REPORTS_AUTO_HIDE_AFTER` | Content is hidden at once when this many **different** people have an open report on it, until an admin decides. Works only for a target with `HidesContent`. A dismissal brings back what was hidden this way. |
| `limit-per-day` | `20` (default), `10`, `50` | `REPORTS_LIMIT_PER_DAY` | New reports one person may send in 24 hours. Reporting an item again is not a new report. |

Blocking has no option: it is always on with the module.

## Client endpoints (`/api/v1/client`)

- `GET reports/reasons`: the reasons and the types that can be reported.
- `POST reports`: `type`, `id`, `reason`, optional `note` (up to 1000 characters). `201` for a new report; `200` with the first report when this user already has one open on the item. `404` for an item that is unknown or hidden, `422` for your own content, `429` over the daily limit.
- `GET blocks`, `PUT blocks/{user}` (again is fine), `DELETE blocks/{user}` (always succeeds). Only an active user who is not staff can be blocked; any other id, staff included, is the same `404` as an id that does not exist.
- What comes back about the other person is as little as possible, because a block can be made on any active id and must not become a way to read names: the `PUT` answer holds only `user_id` and `blocked`, and the list shows the id (to unblock) and a **first name**. A project that already shows that person to this user (a chat thread, a provider page, an order) shows the full name or photo from its own data by `user_id`; do not widen this list.
- A person can make `blocks_per_day` new blocks a day (config `reports.blocks_per_day`, default 30; a fixed limit, not an install option). Lifting a block does not give the count back; blocking someone already blocked is not a new block. Over the limit: `429 BLOCK_LIMIT_REACHED`.

## Admin endpoints (`/api/v1/admin`, permission = route name)

- `GET reports`: newest first; filters `status` (`open`, `dismissed`, `actioned`), `reason`, `target_type`, `target_id`, `reporter_id`, `reported_user_id`, `per_page`.
- `GET reports/{report}`: the report with the content as it is now (`current`, null when the item is gone) and as it was (`target.snapshot`), and how many reports the same item has.
- `POST reports/{report}/decision`: `decision` (`dismissed` or `actioned`), `note`, `hide_content`. Every open report on the same item is decided with it. `actioned` hides the content when the target can (turn it off with `hide_content: false`); `dismissed` shows again what the auto-hide hid. `hide_content: true` on a target that cannot hide is `422`. The hide and the record are one transaction: when the owner's hide fails, nothing is recorded.
- `POST reports/{report}/restore-content`: brings back hidden content.

A decision is written to the audit log when the audit module is installed.

## Blocking and other modules

`Modules\Reports\Blocks::between($a, $b)` is true when one blocked the other; `Blocks::among($userId, $ids)` returns which of the ids have a block with that user. A module that uses them asks `class_exists(\Modules\Reports\Blocks::class)` first.

- **Chat** (needs chat 0.3.0; the link `links/chat`): a block works both ways for **new** messages and new threads; old messages stay readable. The refusal is `403 CHAT_SEND_REFUSED`, "This message could not be sent.", the same as any other refused send: the blocked person is not told they are blocked. In a conversation with several people (a provider's team) a message is written to the **other side** (chat says which side each person is on): it is refused only when the sender has a block with **everyone on the other side**. So a team member the customer blocked cannot write to that customer even though the owner is not blocked, while the customer can still write to the provider; the blocked member is not notified of the customer's message and can still read the thread, which is shared. When everyone is on one side, the others are everyone else. Chat has no support or admin senders, so none is exempt.
- **Reviews**: a block does not hide reviews (they are public and about a provider, not a conversation); a review can be reported.

## Account deletion

Blocks in both directions are removed. What the deleted person reported keeps its reason and decision and loses the note and the link to them. Reports about them (and the content kept as evidence) lose the stored label and content, and keep the reason and the decision.

## Tests

`modules-optional/reports/tests` need only identity (the admin tests also need admin); the link tests in `links/` need chat or reviews:

```powershell
php artisan test --filter=ReportsTest
php artisan test --filter=ReportsAdminTest
php artisan test --filter=BlocksTest
php artisan test --filter=ReportsChatLinkTest      # needs chat
php artisan test --filter=ReportsReviewsLinkTest   # needs reviews
```

A skipped test is not a pass.
