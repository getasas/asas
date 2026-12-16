# Providers module (`kit/providers` 0.1.0)

A **provider** is a business that sells through the platform (a clinic, a shop, a salon). A client applies, an admin approves, and the provider's owner (and, with the `team` option, its managers and staff) work through `/api/v1/provider/{provider}/...`. Depends on **identity**, **admin**, **approvals** and **ledger**.

## Install

```powershell
asas add providers --project <path>
asas add providers --project <path> --option providers.members=team
```

Then `php artisan migrate` and `php artisan permissions:sync` (the admin permissions). The module schedules `providers:alert-debts` daily.

## Options

| Option | Values | Env | Meaning |
|---|---|---|---|
| `members` | `owner-only` (default), `team` | `PROVIDERS_MEMBERS` | `team` adds invitations, members, leave. The `provider_members` table exists either way. The team routes are registered at boot, so changing it needs a restart. |
| `block-on-debt` | `off` (default), `on` | `PROVIDERS_BLOCK_ON_DEBT` | On: a provider whose debt is partly older than 30 days (`debt_block_after_days`) cannot use the abilities in `new_work_abilities` (403 `PROVIDER_HAS_DEBT`) until that old part is paid or written off. |
| `notify-super-admins` | `off` (default), `on` | `PROVIDERS_NOTIFY_SUPER_ADMINS` | Debt alerts reach holders of `admin.providers.debts`; super admins too only when on. |

## Who can do what

Provider routes use `provider.can:<ability>`, never `rbac.auto` (that stays for platform staff). A user is one account: a client and a member of one or several providers at the same time, on the same login. The middleware checks, on every request, that the user is a member of the provider **in the URL** (a non-member gets **404**), that the provider's status allows the ability, then that the member's role grants it.

| Role | Abilities (edit in `config/providers.php`) |
|---|---|
| owner | everything, including payout and bank details, members, closing the provider |
| manager | `work.*`, profile view and edit, earnings view, members view |
| staff | `work.*` only: no money, members or settings |

| Status | Still allowed |
|---|---|
| `pending` (application waits) | profile view and edit, `application.resubmit` |
| `active` | by role |
| `suspended` | profile view, members view |
| `closed` | profile view |

Other modules (bookings, orders) name their routes with their own abilities, for example `provider.can:work.bookings`, and add them to the map. `work.*` matches all of them; a new-job action uses `work.new` (or add its ability to `new_work_abilities`) so `block-on-debt` applies.

## Becoming a provider

1. `POST /client/provider-applications` with `name_ar` (required) and the profile fields. The provider is `pending`, the client is its owner, and an approval request "become active" is submitted.
2. The staff holding `admin.approvals.index` see it in the approvals inbox and approve or reject with a reason.
3. After a rejection the owner fixes the profile (`PUT /provider/{id}/profile`) and sends `POST /provider/{id}/application/resubmit`. `GET profile` shows `last_rejection.reason` and `pending_change`.

Later profile edits: `name_*`, `logo`, `commercial_registration`, `tax_number` wait for approval once the provider is active (config `approval_fields`); descriptions and contact fields apply at once. Only one request waits per provider at a time (409 while one is pending). While `pending`, the whole profile applies at once, because the application is what the admin reviews.

**Bank details** (`PUT /provider/{id}/payout`, owner only, Saudi IBAN: `SA` and 22 characters) always wait for approval. They are encrypted at rest, also inside the approval request; the admin sees the readable value in the approvals `show` (`PresentsApproval`); the provider API shows only the last four characters of the IBAN.

## Endpoints

Public (no login): `GET /client/provider-directory` and `GET /client/provider-directory/{id}`, the active providers a customer can book (see "Finding a provider").

Client (logged in): `POST /client/provider-applications`, `GET /client/providers` (my memberships, **not** a list of providers), `GET /client/provider-invites`, `POST /client/provider-invites/accept` (token), `POST /client/provider-invites/{invite}/accept`.

Provider (`/provider/{provider}/...`): `GET|PUT profile`, `POST application/resubmit`, `POST close`, `GET|PUT payout`, `GET earnings`; with `team`: `GET members`, `DELETE members/{member}`, `POST leave`, `GET|POST invites`, `DELETE invites/{invite}`.

Admin (`rbac.auto`, permissions from `permissions:sync`): `admin.providers.index|show|suspend|activate|close|gateway|debts|debts.show|debts.paid|debts.write-off`. Applications and bank changes are decided in `admin.approvals.*`.

### Finding a provider (public directory)

`GET /api/v1/client/provider-directory?q=&per_page=&page=` lists the **active** providers and `GET /api/v1/client/provider-directory/{id}` shows one. No login is needed (a customer's token works too, and is not required), the route is throttled to 60 a minute, and the list has the same shape as the other lists (`items` and `meta` with `page`, `per_page`, `total`, `last_page`; `per_page` defaults to `providers.per_page` and is capped by `providers.max_per_page`). `q` matches the Arabic or English name. A pending, suspended or closed provider never appears and its detail is 404 (the same 404 as an unknown id). The `id` is the `provider_id` that bookings' `services`, `slots` and booking calls take.

```json
GET /api/v1/client/provider-directory?q=glow
{ "status": "success", "data": {
  "items": [ { "id": 3, "name_ar": "صالون لمعة", "name_en": "Glow Salon", "description_ar": null, "description_en": "Hair and nails", "logo": "https://example.test/storage/media/abc.webp" } ],
  "meta": { "page": 1, "per_page": 20, "total": 1, "last_page": 1 } } }
```

Only these six fields are public (`PublicProviderResource`): never members, phone or email, commercial registration, tax number, bank details, earnings, debts or approval notes. The route is not `GET /client/providers`: that one is the signed-in user's own memberships. Filters by city or category, sorting and distance are not built (a provider has no city or category column here); a project adds them on its own copy.

### Team invitations (`members=team`)

`POST /provider/1/invites` `{"role": "staff", "phone": "0551234567"}` (or `email`) returns the invitation and the plain `token` once; only its hash is stored. The link is the token; the proof is the invited person's own **verified** phone or email on their logged-in account, so a forwarded link is useless to anyone else. It expires after 7 days; a new invitation to the same phone or email revokes the older one; it is single use. The `ProviderInviteCreated` event carries the token so the project can send it by SMS or email. The last owner cannot leave (409).

## Money (SAR)

The platform does not hold the provider's money: the **ledger** records what the provider earned and what it owes. `GET /provider/1/earnings` returns `earnings`, `owes` and `net` (earnings minus the debt). The applicant is told the decision on an application (approved, or rejected with the reason) by an inbox notification when the notifications module is installed. An open `provider_owes` balance is a debt to the platform: a chargeback (the provider's own share; the platform pays the gateway's fee), or a refund share the gateway took from the platform instead of the provider (an admin records it in payments). A split refund the gateway takes back from the provider's wallet is **not** a debt: it lowers `earnings`. Debts are listed for the admin and **collected by hand**; nothing is taken from the provider's earnings automatically:

```json
GET /api/v1/admin/providers/debts
{ "status": "success", "data": [
  { "provider_id": 1, "name_ar": "مزود", "name_en": "Acme", "currency": "SAR",
    "owes": { "minor": 10000, "amount": "100.00" }, "since": "2026-10-30T09:00:00+00:00", "days_open": 40 } ] }
```

Each row also has `overdue` (the part older than 30 days).

**Collecting a debt** (`ProviderDebts`, permission per route):

- `GET /admin/providers/{id}/debt` (`admin.providers.debts.show`): `open`, `overdue`, `since`, `days_open`, each open debt (ledger entry, kind, payment, refund or chargeback reference, amount, what is still open, date) and what was paid or written off.
- `POST /admin/providers/{id}/debt/paid` (`admin.providers.debts.paid`) `{"amount": 5000, "reference": "TRF-123", "note": "..."}`: the provider paid by bank transfer. Posts `debt_collected` (platform, match it against the bank statement) and lowers `provider_owes`.
- `POST /admin/providers/{id}/debt/write-off` (`admin.providers.debts.write-off`) `{"amount": 5000, "reference": "WO-7", "reason": "..."}`: any admin holding the permission, a reason is required, no second approver. Posts `debt_written_off` (a platform expense).
- Both clear the **oldest** debt first, across all the provider's ledger owners. The `reference` makes it safe to send twice: the same reference, action and amount returns the first entry; anything else under it is 409 `PROVIDER_DEBT_REFERENCE_CONFLICT`. More than is open is 422.
- **To be confirmed by the accountant:** the VAT treatment of a write-off (is the commission VAT on a written-off chargeback recoverable?). The kit posts the write-off as an expense and nothing to VAT.
- **Recovering from future payments** (a smaller split) is not built: `Contracts\DebtRecovery` is the seam, the default `NoDebtRecovery` keeps nothing back.

**Block-on-debt** (option `on`): only a debt older than `debt_block_after_days` (30) blocks new work; the block lifts as soon as nothing open is that old (a newer debt alone does not block).

**Notices** (with the notifications module): the provider's owners get an inbox notice when a debt is created (any ledger entry that debits its `provider_owes`, via `EntryPosted`) and once when it has been open 30 days. The holders of `admin.providers.debts` are notified after 30 days and again every 7 days while it stays open.

**Seam.** `ProviderMoneySeam` says which ledger owners belong to a provider. Without payments the provider itself is the owner. With payments 0.6 or later, `PaymentsMoneySeam` adds the `PaymentDestination` rows linked to the provider: `PUT /admin/providers/{id}/gateway-destination` links the row of that gateway id (a row a payment creates later is linked on first read), earlier rows keep their history when the id changes, and a row already linked to another model is never taken.

## Known limits (0.1)

- One pending approval per provider: a profile change, a bank change and the application block each other (409).
- The debts list walks all providers in chunks; fine up to thousands, add an indexed balance table later if needed.
- A closed provider frees its gateway id on the providers side, but its `PaymentDestination` row stays linked to it (the history stays with its owner), so a new provider cannot reuse that id: it needs a new destination at the gateway.
- No commission invoices, payouts or bookings here (other modules).

## Tests

`modules/Providers/tests`: application, provider directory, abilities, status, profile and bank approval, team, debts and alerts, ledger conformance. Run in a project with MySQL or sqlite; `ProvidersTeamTest` skips its option-specific cases when the project was installed with the other `members` value.
