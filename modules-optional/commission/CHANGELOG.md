# Changelog

## 0.3.1

Migration files re-dated into the past, same order among all modules: `2026_12_16_000300` (create_commission_tables, was `2026_12_21_000100`); `2026_12_16_000400` (create_commission_reconciliation_tables, was `2026_12_21_000200`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

## 0.3.0

Arabic and English messages (2026-12-14). Council: `docs/pieces/council/2026-12-13-arabic-text.md`. New projects only.

- Every message of the module has its Arabic line in `lang/ar.json` (9 lines), loaded by `ModuleServiceProvider`. The English sentence stays the key; the language comes from `Accept-Language`, then `APP_LOCALE`.
- Field names in validation errors: the admin statement, document and reconciliation filters and bodies name their fields (provider, document type, items per page, status, from date, to date, payment gateway, note).
- No English text changed. The printable invoice (`resources/views`) is not part of this change.
- Tests: new `CommissionArabicTest` (1). Written, not run.

## 0.2.0

Provider debt paths (needs payments 0.9.0).

- **Chargebacks:** the platform's part of a chargeback (`payment.chargeback_split`) goes on a credit note like a refund, line description "Chargeback of commission on payment ..."; a dispute won later (`payment.chargeback_won`) is invoiced again ("Commission on payment (dispute won) ..."). The kinds are `Attribution::INVOICE_KINDS` and `Attribution::CREDIT_KINDS`.
- **Sale refunds are not commission:** a refund of the platform's own sale (payments 0.9.0 posts it as `payment.sale_refund`) is no longer listed as an unattributed posting forever.
- **Late entries** (council default, kept as it was built): an entry for a period already closed goes on the next close's document, issued then; each line keeps its own date and a credit line points at the invoiced line of the original supply. Proven for a late chargeback.
- **Settlement reconciliation compares `earnings` only.** A split refund now lowers the destination's earnings (the gateway took it back from the wallet); debts (`provider_owes`: chargebacks, refunds the platform bore) are collected by hand and the gateway never nets them, so counting them gave a false mismatch.
- `refund_debt` on a statement stays information only; its text now says what it is (chargebacks and refunds the platform bore, collected by hand in providers).

## 0.1.0

First release.

- Statements per provider and period (option `period`: `monthly` default, `weekly`), built from ledger postings only. A closed period is immutable and closing twice changes nothing.
- A commission tax invoice per statement and, for refunded commission, a credit note that names the invoice it reverses. One gapless series (a locked sequence row, the number comes back on a rollback); option `numbering`: `yearly` default (`COM-2026-000001`) or `continuous`.
- VAT per line exactly as the ledger posted it; a document's total is the sum of its lines. Seller and buyer are snapshotted on each document; a content hash is stored; the printable HTML is rendered from the stored snapshot. Documents, statements and lines cannot be updated or deleted (only the authority result can be written).
- Attribution is exact or nothing: a payment with one split destination that is linked to a provider. Everything else is listed (`GET /admin/commission/unattributed`), counted at every close, sent as `CommissionUnattributed`, and invoiced in the first close after it can be attributed.
- Seam `InvoiceAuthority` (default does nothing), called after commit; `commission:submit-pending` retries.
- Command `commission:close-period` (scheduled daily 02:30, safe twice, safe on two servers).
- Settlement reconciliation: `commission:reconcile` (daily 03:30) and `admin.commission.reconciliations.*` compare what the gateway paid to each destination in a window with what the ledger says (earnings less refund debts); differences are stored per destination, listed, and acknowledged with a note. Needs the payments contract `ReportsSettlements` (payments 0.7.1: only the stub driver implements it; a real driver answers "not supported" and nothing is faked). No money moves.
- Not in 0.1: proportional attribution for several destinations, a PDF file, ZATCA phase 2 (QR and hash chain).
