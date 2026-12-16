# Changelog

## 0.4.0

A public provider directory, so a customer can find the `provider_id` that bookings (services, slots, booking) need. Before, no customer route listed providers: `GET client/providers` is the signed-in user's own memberships. An addition, not a breaking change: no existing route, field or table changes, and no migration.

- `GET /api/v1/client/provider-directory` (route `client.provider-directory.index`) and `GET /api/v1/client/provider-directory/{provider}` (`client.provider-directory.show`): public (the guest group, no login; any customer login works too), throttled 60 a minute. Only **active** providers appear; a pending, suspended, closed or unknown provider is the same 404 on the detail.
- The list takes `q` (matches the Arabic or English name), `per_page` (default `providers.per_page`, capped by `providers.max_per_page`) and `page`, and answers `{items, meta: {page, per_page, total, last_page}}` like the other lists.
- Public data only (`Http\Resources\PublicProviderResource`): `id`, `name_ar`, `name_en`, `description_ar`, `description_en`, `logo`. Never members, contact details, commercial registration or tax numbers, bank details, money, debts or approval notes.
- Arabic lines for the two new field names (`Search`, `Items per page`).
- Test: `ProviderDirectoryTest`.
- Not built: filters by city or category (a provider has neither column here), sorting, distance. A project adds them on its own copy of the controller.

## 0.3.0

Messages in Arabic and English (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7).

- Every message of the module has its Arabic line in `lang/ar.json` (loaded by `ModuleServiceProvider`); the language follows `Accept-Language`.
- The rejection notice with a reason is one sentence (`Your provider application was rejected. :reason`); the English text the applicant reads is unchanged.
- The form requests name their fields in `attributes()`, so validation errors read the field name in the request language.
- Test: `ProvidersArabicTest`.

## 0.2.0

Provider debt paths (lead's answers 2026-12-13). Works with payments 0.9.0 (a split refund is no longer a debt; chargebacks and platform-borne refund shares are).

- **Debts are collected by hand** (`Services\ProviderDebts`): `close($provider, PAID|WRITE_OFF, $amount, $reference, $reason)`, oldest debt first across the provider's ledger owners, once per reference (409 `PROVIDER_DEBT_REFERENCE_CONFLICT` otherwise; more than is open is 422 `PROVIDER_DEBT_NOT_ALLOWED`). New platform account types `debt_collected` and `debt_written_off` (debit-normal). A write-off needs a reason; any admin with the permission may do it, no second approver. Its VAT treatment is to be confirmed by the accountant (README).
- Admin endpoints (rbac.auto): `admin.providers.debts.show` (`GET /admin/providers/{id}/debt`: open, overdue, each debt with its source, what was paid or written off), `admin.providers.debts.paid`, `admin.providers.debts.write-off`. The debts list also shows `overdue`.
- **Block-on-debt now looks at overdue debt only:** a provider is blocked from new work while part of its debt is older than `providers.debt_block_after_days` (30), and the block lifts when nothing open is that old (before: any debt blocked, and nothing ever cleared it). `ProviderMoney::hasOverdueDebt()`; `oldestOpenDebtAt()` now comes from `ProviderDebts::openDebits()` (ordered by posting date).
- **Notices to the provider** (with the notifications module): its owners are told when a debt is created (listener `NotifyProviderOfDebt` on the ledger's `EntryPosted`, for any debit of its `provider_owes`) and once when it has been open 30 days (`providers:alert-debts`; admins still get the weekly repeat).
- Seam `Contracts\DebtRecovery` (default `NoDebtRecovery`: keeps nothing) for recovering a debt from future payments with a smaller split later.
- The old text "taken from the next earnings" is gone everywhere: it was never built and is no longer the decision.
- Tests: `ProviderDebtCollectionTest`; the two block tests in `ProvidersDebtTest` use a debt older than 30 days.

## 0.1.2

- Test fix: the two debt-alert tests skip when the notifications module is absent (the code already sends nothing without it).

## 0.1.1

- `GET /provider/{id}/earnings` has a `net` line: earnings minus what the provider owes (negative when the debt is larger).
- The applicant is told the decision on a provider application (database notification, scenarios `provider_application_approved` and `provider_application_rejected`, with the reason). Needs the notifications module; without it nothing is sent.
- Not built (custom work): a public list of providers.

## 0.1.0

First release (council 2026-12-09-providers-design).

- `providers`, `provider_members` (owner, manager, staff), `provider_invites`; morph alias `provider`. Bank details encrypted at rest (also inside the approval request).
- A client applies; the provider starts `pending` with the client as owner; an admin decides in the approvals inbox. Later changes to name, logo, registration and tax number, and every bank change, go through approvals; other profile fields apply at once.
- `provider.can:<ability>` middleware and the ability map in `config/providers.php` (owner, manager, staff, and what each status allows). Non-members get 404. Provider routes never use `rbac.auto`; admin routes always do.
- Option `members`: `owner-only` (default) or `team` (invitations by phone or email, 7 days, accept, revoke, leave, remove; the last owner cannot leave).
- Option `block-on-debt`: `off` (default) or `on` (a provider that owes the platform cannot take new work).
- Option `notify-super-admins`: `off` (default).
- Admin: list, show, suspend, activate, close, gateway destination, open debts; `providers:alert-debts` (daily) notifies holders of `admin.providers.debts` about debts open over 30 days, again every 7.
- Earnings and debts are read from the ledger through `ProviderMoneySeam`. Without payments the provider itself is the ledger owner (`LocalMoneySeam`); with payments 0.6 or later (`PaymentsMoneySeam`) the owners are the provider and its `PaymentDestination` rows: setting the gateway destination id links the row, a row created by a later payment is linked on first read, rows linked earlier keep their history when the id changes, and a row linked to another model is never taken.
- Closing a provider also rejects its waiting approval request, and an approval to `active` is refused (409) unless the provider is `pending`, so a closed provider cannot be reopened by approval; `ProviderStatusChanged` carries the real previous status.
- A gateway destination id belongs to one open provider (409 `PROVIDER_DESTINATION_TAKEN`), also when its payments row is linked to another owner.
- Depends on identity, admin, approvals, ledger.
