# Commission module (`kit/commission` 0.1.0)

For a marketplace whose payments are split by the gateway (`payments.split=on`, Tap): the gateway pays each provider its share at charge time, and the platform keeps a commission plus VAT on it. This module gives each provider a **statement** per period and a **tax invoice** (and, for refunds, a **credit note**) for that commission, built from ledger postings only. It moves no money and stores no rates (the rate comes from the bookings `BookingCommission` contract, and payments posts the result). Depends on **identity, admin, ledger, payments, providers**. The module is `legal`: list `commission` under `acknowledged` in the plan; the client's accountant should confirm the numbering and the VAT rule before go-live.

## Install

```powershell
asas add commission --project <path>
asas add commission --project <path> --option commission.period=weekly --option commission.numbering=continuous
```

Then `php artisan migrate` and `php artisan permissions:sync` (the admin permissions). Set the seller in `.env`: `COMMISSION_SELLER_NAME`, `_VAT_NUMBER`, `_CR`, `_ADDRESS`. The command `commission:close-period` is scheduled daily at 02:30; the project needs the Laravel scheduler running.

## Options

| Option | Values | Env | Meaning |
|---|---|---|---|
| `period` | `monthly` (default), `weekly` | `COMMISSION_PERIOD` | A calendar month, or Monday to Sunday, in `COMMISSION_TIMEZONE` (Asia/Riyadh). |
| `numbering` | `yearly` (default), `continuous` | `COMMISSION_NUMBERING` | `COM-2026-000001`, the counter restarts each year and the year is the period end's (a December statement closed in January is still `COM-2026`); or `COM-000001`, one running counter. Changing it later starts a new series (not reversible without a gap in the accountant's eyes). |

## What is built

- **Close.** `commission:close-period` (also `POST /admin/commission/close`) closes every completed period that has commission waiting: for each provider, every attributed commission posting not yet invoiced and older than the period's end. A closed period is immutable; closing twice finds the first statement (the provider row is locked, `(provider, period)` is unique); the events `CommissionDocumentIssued`, `CommissionStatementClosed` go out after the transaction commits.
- **Invoice and credit note.** Commission earned goes on the **invoice** (all positive). Commission given back by a refund goes on a **credit note** of the close in which the refund is picked up, each line pointing at the invoice line of the payment it reverses, the header naming the invoice numbers. A refund of a payment that is not invoiced yet waits (it is listed). Invoices and credit notes share one gapless series: the sequence row is locked in the issuing transaction, a rollback gives the number back. Nothing is ever edited or deleted (the models refuse); a mistake is fixed with a credit note.
- **VAT.** Each line carries the commission and VAT exactly as the ledger posted them (rate and rule are on the ledger entry); a document's total is the sum of its lines. Nothing is recomputed.
- **Snapshots.** Seller (from config) and buyer (the provider: names, VAT number, CR, contact, `vat_registered`) are copied onto each document at issue, with a content hash; the HTML print is rendered from the stored snapshot, so a reprint never changes. A provider without a VAT number is still invoiced, flagged `vat_registered: false`; whether that needs another kind of document is a question for the accountant.
- **ZATCA seam.** `Contracts\InvoiceAuthority` (`enabled()`, `submit($document)`): the default binding does nothing. A later module rebinds it; the result is stored in `authority`, a failure leaves the document pending and `commission:submit-pending` (hourly) tries again. No QR or hash chain here (phase 2, per client).
- **`refund_debt`** on a statement is information: what the provider came to owe in the period (chargebacks and refund shares the platform bore). It is collected by hand in the providers module (paid by transfer or written off), never taken from this statement.
- **Chargebacks.** The platform's part of a chargeback goes on a credit note like a refund ("Chargeback of commission on payment ..."); a dispute won later is invoiced again. A refund of the platform's own sale (no split) is not commission and is never listed.
- **Late entries.** An entry for a period that is already closed goes on the next close's document, issued then; each line keeps its own date, and a credit line points at the invoiced line of the original supply (council 2026-12-13, lead's answer: the default; to be confirmed with the client's accountant).

## Attribution: exact or listed, never guessed

The ledger posts the platform's commission to the platform account; only the entry's meta holds the payment id. A posting is attributed to a provider only when the payment has **one** split destination and that destination row is linked to a provider (`PUT /admin/providers/{id}/gateway-destination`). Anything else (several destinations, destination not linked, a refund whose payment is not invoiced) is **not invoiced**: it is listed at `GET /admin/commission/unattributed`, counted in the close command's output (a warning), sent as the `CommissionUnattributed` event, and invoiced in the first close after it can be attributed. Other providers still close. Bookings always split to one provider, so they are covered.

## Settlement reconciliation

`commission:reconcile` (daily 03:30, yesterday's window; `--from`, `--to`) and `POST /admin/commission/reconciliations` (`from`, `to`, optional `driver`) ask the payment driver what the gateway paid to each split destination in the window and put it next to what the ledger says that destination earned (its `earnings`: split payments less the refunds the gateway took back from it; debts such as chargebacks are collected by hand and are not part of it). One item per destination: `ledger`, `reported`, `difference`, status `matched`, `mismatch` or `acknowledged`; `GET /admin/commission/reconciliations[/{id}?status=mismatch]` lists them, `POST .../items/{item}/acknowledge` with a `note` records that someone looked. The driver side is the optional payments contract `ReportsSettlements` (payments 0.7.1): **only the stub driver implements it** (a fake: the splits of the payments paid in the window; `Cache::put('payments.stub.settlement_report', [...])` makes it disagree). A real driver (Tap, Moyasar...) answers **not supported**: the command says so, the API returns `supported: false`, nothing is faked. A real Tap report is a later piece and needs a sandbox.

A mismatch is not always an error: gateway fees taken from the provider's share, a payout date that falls in another window, a refund the gateway took back later. Hence the window, `commission.reconcile_tolerance_minor` (0), and the acknowledge note. No money moves.

## Endpoints

Provider (`/api/v1/provider/{provider}/commission/...`, ability `earnings.view`: owner and manager; a non-member gets 404, staff 403): `GET statements`, `GET statements/{id}`, `GET documents/{id}`, `GET documents/{id}/print`.

Admin (`rbac.auto`): `admin.commission.statements.index|show`, `documents.index|show|print`, `unattributed`, `close`.

Reconciliation: `admin.commission.reconciliations.index|show|store|acknowledge`.

`print` returns `text/html; charset=UTF-8` (Arabic and English labels, RTL): open it with the bearer token (fetch it and show or print the blob; a browser tab cannot send the header) and print or save as PDF. No PDF library is installed.

## Money

Amounts are integers in minor units, `{minor, amount}`; the currency is the project's. The module reads the ledger and writes nothing to it, so there is no ledger conformance test here (nothing is posted); the tests check that the invoice equals the ledger's commission and VAT balances and that the close posts nothing.

## Known limits (0.1)

- A payment split between several destinations is not attributed (no proportional guessing). A later payments version should stamp the provider on the commission posting; then this module can read it.
- The period is read by when the ledger entry was posted, not by when the customer paid.
- Reconciliation works with the stub driver only; no real gateway report is built.
- A gap between two invoices cannot happen inside this module; a number lost to a hand edit in the database is outside its reach.

## Tests

`modules/Commission/tests`: close, immutability, numbering and rollback, credit notes, unattributed, weekly period, seam, API. They set every option they depend on themselves (`config([...])`). Run on sqlite; the sequence row lock is a no-op there, so the two-processes race on numbers is **not** proven (MySQL not run).
