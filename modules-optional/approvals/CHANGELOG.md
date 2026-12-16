# Changelog

## 0.3.0

Arabic and English messages (2026-12-14). Council: `docs/pieces/council/2026-12-13-arabic-text.md`. New projects only.

- Every message of the module has its Arabic line in `lang/ar.json` (13 lines), loaded by `ModuleServiceProvider`. The English sentence stays the key; the language comes from `Accept-Language`, then `APP_LOCALE`.
- Field names in validation errors: `RejectApprovalRequest::attributes()` (reason, rejected fields) and the filters of the admin list (status, record type, submitted by, items per page).
- No English text changed.
- Tests: new `ApprovalsArabicTest` (1). Written, not run.

## 0.2.2

- Test fix: `ApprovalsConcurrencyTest` carries its own copy of the parallel-worker helper instead of using the ledger's trait, whose absence was a PHP fatal that stopped the whole run when approvals is installed alone.

## 0.2.1

- The inbox notification falls back to the super admins when no staff holds `admin.approvals.index` (a fresh project), so a new request always reaches someone; with `notify-super-admins=on` they get it anyway, and nobody gets it twice.

## 0.2.0

- Admin API under `rbac.auto` (loads only when the admin module is installed): `admin.approvals.index` (pending by default; `status`, `type`, `submitted_by_id`, `per_page`), `show` (each proposed field against the original and the live value, with a `stale` flag), `approve`, `reject` (reason required, `rejected_fields` must be proposed fields). Permissions come from `permissions:sync`.
- Inbox notification: on submit, the staff who hold `admin.approvals.index` (`PermissionHolders`, identity 0.4.0) get a database notification through the notifications module. Super admins are left out unless `APPROVALS_NOTIFY_SUPER_ADMINS=on` (install option `notify-super-admins`). Without identity or notifications it does nothing; it never fails a submit.
- `ContractsPresentsApproval` (optional): a model that stores a proposed value in a form the admin cannot read (for example encrypted bank details) implements `presentApprovalValue($field, $value)`; the admin `show` then displays what it returns for the proposed, original and live values. The stored request is unchanged.
- `Approvals::staleFields()` (public) names the proposed fields whose live value changed since submission.
- MySQL race test: two or more admins deciding one request at once, exactly one wins, the live record matches the decision. Run on MySQL on an empty test database; skipped on sqlite (a skip is not a pass).
- No migration: 0.1.0 projects update by copying the module. Additive; nothing from 0.1.0 changed.

## 0.1.0

- First release: `Approvable` contract, `RequiresApproval` trait, `approval_requests` table, `Approvals` service (submit, approve, reject), one pending request per record, stale-approval guard, events after commit. No HTTP.
