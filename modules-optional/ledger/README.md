# Ledger module (`kit/ledger` 0.1.1)

The money foundation. Every module that records money (payments, commission, payouts, invoices, wallet credit, subscriptions) posts here, through one API. Amounts are integers in minor units (`App\Support\Money`); no float anywhere.

**The platform holds no users' money** (lead, 2026-12-09). The gateway splits each payment: the provider's share and the platform's commission go straight to each side. This ledger is a record of who earned, owes and was paid what, reconciled against the gateway's settlements. It is not a stored-value balance, and no account here is money a user can spend or withdraw.

## Install

`asas new <name> --module ledger` (or as a dependency of a money module). Then `php artisan migrate` and schedule `ledger:verify` daily; alert on a non-zero exit. No env keys: the currency is the project's (`config('project.currency')`, see `config/project.php`).

## Concepts

- **Account**: owner + type + currency, created on first use. The owner is any saved model (stored by its morph alias) or the platform (`new Platform`, stored as `platform`, 0). One currency per account.
- **Entry**: one business event, under a unique idempotency key. Its lines sum to zero (debit positive, credit negative) and use one currency. Append-only: a correction is a reversal entry.
- **Balance**: the sum of the account's lines, on its normal side. `post()` keeps it in `ledger_accounts.balance_minor`, in the same transaction and under the account's row lock; `ledger:verify` checks every stored balance against the lines.

## Account types (frozen; a rename is a data migration in every project)

| Type | Normal | Meaning |
|---|---|---|
| `receivable` | debit | The gateway owes the platform this; money in settlement. |
| `earnings` | credit | What a provider earned from a sale. |
| `commission` | credit | Platform revenue: its cut of each sale. |
| `vat_payable` | credit | Output VAT owed by the account's owner (the platform for its commission). |
| `gateway_fees` | debit | Fees the gateway deducted. |
| `refunds` | debit | Money returned to customers. |
| `provider_owes` | debit | A provider's debt to the platform after a refund or chargeback. |
| `settled` | debit | What the gateway paid into the platform's own bank account. |
| `adjustment` | debit | A manual correction, always with a reason. |

A module adds its own type in its provider: `AccountType::register('customer_credit', AccountType::CREDIT, 'Store credit ...')`. Never a database enum.

## Posting

```php
use Modules\Ledger\{AccountType, Ledger, Line, Platform};
use Modules\Ledger\Support\{Allocator, Rounding};

$ledger = app(Ledger::class);
$total  = Money::ofMinor(11500, 'SAR');
$split  = Allocator::ratePart($total, '10');           // commission 1150, provider 10350

// Key = the gateway's own id, so reconciliation matches one to one.
$ledger->post("payment:{$gatewayId}:captured", 'payment.captured', [
    Line::debit(new Platform, AccountType::RECEIVABLE, $total),
    Line::credit($provider, AccountType::EARNINGS, $split['rest']),
    Line::credit(new Platform, AccountType::COMMISSION, $split['part']),
], rule: Rounding::RATE_PART_HALF_UP);

// Settlement report: the gateway paid the provider directly and the platform its share minus fees.
$ledger->post("settlement:{$settlementId}", 'settlement', [
    Line::debit($provider, AccountType::EARNINGS, $split['rest'])->noOverdraft(),
    Line::debit(new Platform, AccountType::GATEWAY_FEES, $fees),
    Line::debit(new Platform, AccountType::SETTLED, $split['part']->subtract($fees)),
    Line::credit(new Platform, AccountType::RECEIVABLE, $total),
]);

// Refund after the split, keyed by the gateway refund id: the money went back to the customer, then
// who bears it: the commission is given back and the provider's share becomes a debt to the platform,
// cleared by a later settlement that deducts it.
$ledger->post("refund:{$refundId}", 'payment.refunded', [
    Line::debit(new Platform, AccountType::REFUNDS, $total),
    Line::credit(new Platform, AccountType::RECEIVABLE, $total),
]);
$ledger->post("refund:{$refundId}:split", 'payment.refund_split', [
    Line::debit(new Platform, AccountType::COMMISSION, $split['part']),
    Line::debit($provider, AccountType::PROVIDER_OWES, $split['rest']),
    Line::credit(new Platform, AccountType::REFUNDS, $total),
]);

$ledger->reverse($entry, "void:{$gatewayId}", 'Voided by the gateway');   // exact opposite, once
$ledger->balance($provider, AccountType::EARNINGS);                          // Money; creates nothing
$ledger->open($user, 'customer_credit');                                     // find or create the account, empty
```

Rules of `post()`: at least two lines, one currency, debits equal credits (else `InvalidArgumentException`, a programmer error). The same key with the same content returns the first entry (`$entry->replayed === true`) and writes nothing; the same key with other content throws `IdempotencyConflict` (409). A line with `->noOverdraft()` refuses to take its account below zero (`Overdraft`, 422), checked against the locked account row, so it counts every committed posting (also under MySQL's REPEATABLE READ, where a plain read in a transaction can be stale). Accounts are locked in id order, so two postings never deadlock. A posting that waited for the locks while another with the same key committed returns that entry, as a replay. `EntryPosted` fires after the outermost commit, never on a replay or a rollback. Call `post()` inside your own `DB::transaction` when it must succeed or fail with your own writes.

Never write `ledger_*` tables any other way. The models refuse updates and deletes; `ledger:verify` catches raw SQL (an entry that does not balance, has one line, mixes currencies, a reversal that does not mirror its entry, or a stored balance that differs from the lines).

## Rounding and VAT

Two named rules (`Rounding`), not install options. Record the rule and VAT rate with the entry (`rule:`, `vatRate:`), so a later change never re-states past records.

- `rate_part_half_up` (`Allocator::ratePart`): the rate-based part (commission, VAT) is rounded half-up to the minor unit; the other party gets the rest. The parts always add up to the total.
- `remainder_to_first` (`Allocator::equal`): equal parts, the whole remainder to the first (100 in 3 is 34, 33, 33).
- When the gateway reports the split it made, record the gateway's figures.
- VAT is rounded on each line (`VatLine::fromNet` / `fromGross`, with a quantity); an invoice total is `VatLine::total($lines)`, the sum of the lines, never VAT on the total (lead, 2026-12-09). Rates are decimal strings (`"15"`), the project rate is `config('project.vat_rate')`.

## Conformance test

Every money module passes `Modules\Ledger\Testing\LedgerConformance` before it is merged. Use it in a test class with `RefreshDatabase` and implement `conformancePost(string $key)` with one movement through your module's own API (and `conformanceSplit()` if your module splits amounts). It checks that every entry balances and `ledger:verify` passes, that a replayed reference posts nothing, that the rounding rules give fixed results and lose no minor unit, and that many postings on one account stay consistent. On sqlite it cannot prove row locks under parallel requests: `LedgerConcurrencyTest` proves them for `post()` on MySQL (skipped on sqlite; a skip is not a pass), including a posting that reads, waits for another posting's locks and must then see what that one committed. A module that reads a balance and decides outside `post()` needs its own MySQL race test; `Modules\Ledger\Testing\RunsParallelWorkers` starts the competing processes. Run the race tests against an empty test database, never a real one (they delete rows): `php vendor/bin/phpunit -c phpunit.mysql.xml --filter ConcurrencyTest`.

## Conventions

Morph aliases `ledger_account` and `ledger_entry` are registered by this module's provider. Its migration is `2026_12_10_000100`; a module that depends on the ledger sorts after it. Every money module includes a test using `LedgerConformance`. See `docs/MODULE-CONVENTIONS.md` in the kit.

## Not in 0.1

Reports and statements, multi-currency entries, settlement-file import, approvals of manual adjustments.
