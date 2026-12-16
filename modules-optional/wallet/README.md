# Wallet module (`kit/wallet` 0.2.0)

In-app credit on the ledger. Money is an integer in minor units (halalas, cents, fils); no float is used anywhere. Core code is not edited: the module registers itself through Composer package discovery.

## Credit only, never cash

The platform holds no users' money (lead, 2026-12-09): payments go through gateway split payouts. This wallet is **non-cash credit**: compensation, promotions, a refund given as credit. It is spent inside the app and **never withdrawn, transferred or paid out**. There is no cash option, on purpose: a stored-value balance that users fund with money or withdraw can need a SAMA licence in Saudi Arabia. The module is off in every preset; turn it on only for credit like the above, and check with the client's legal adviser before anything that looks like a top-up.

## Install

`asas new <name> --module wallet` (the `ledger` module comes with it through `depends`). Then `php artisan migrate` and `php artisan permissions:sync` (creates `admin.wallet.adjust`). Schedule `wallet:verify-ledger` with `ledger:verify` (daily is enough) and alert on a non-zero exit.

**0.2 is not an upgrade for 0.1 projects.** It ships fresh migrations only (`wallets` changes shape, `wallet_transactions` is gone); no data is moved. A project on 0.1 stays on 0.1.

Needs the core `App\Support\Money`, `App\Support\ProjectCurrency`, `App\Core\Exceptions\DomainException`, the `idempotency` middleware alias, and the identity and ledger modules.

## How it sits on the ledger

- A wallet is a row in `wallets`: an owner (any model, stored by morph alias, such as `user`), the project currency and a key to one ledger account of type `customer_credit`. One wallet per owner and currency. No balance column: the balance is the sum of the account's lines.
- Every movement is one ledger entry against the platform's `credit_issued` account: a credit is `Dr platform credit_issued / Cr owner customer_credit`, a debit the reverse (with `noOverdraft()`). The platform's `credit_issued` balance therefore always equals all credit outstanding.
- The module registers both account types and the morph alias `wallet` in its provider.
- The ledger key is `wallet:<wallet id>:<reference>`, so a reference is unique per wallet and a replay posts nothing.

## Config (`config/wallet.php`)

| Key | Default |
|---|---|
| `per_page`, `max_per_page` | 20, 100 |

The currency is the project's: `config('project.currency')` (`PROJECT_CURRENCY`, or the country's). `WALLET_CURRENCY` is still read as a fallback by `config/project.php`.

## Endpoints

| Method and path | Route name | Notes |
|---|---|---|
| `GET /api/v1/client/wallet` | `client.wallet.balance` | `balance` (minor), `balance_major` (string), `currency` |
| `GET /api/v1/client/wallet/transactions` | `client.wallet.transactions` | newest first, `?page`, `?per_page` (capped); same item shape as 0.1, `balance_after` computed from the ledger |
| `POST /api/v1/admin/users/{user}/wallet/adjust` | `admin.wallet.adjust` | `rbac.auto`; header `Idempotency-Key` required |

Adjust body: `direction` (`credit`|`debit`), `reason` (3 to 255 chars) and exactly one of `amount` (positive integer, minor units) or `amount_major` (decimal string such as `"12.50"`). The Idempotency-Key becomes the reference (`adjust:<key>`), so a retry can never apply twice, even after the replay cache expires.

## Using it from other code

```php
use Modules\Wallet\Services\WalletService;

$wallets = app(WalletService::class);

// reference = the business event; same reference again = no-op returning the first line
$wallets->credit($user, 5000, 'refund:'.$refund->id, 'Refund as credit');
$wallets->debit($user, 1200, 'order:'.$order->id, 'Order #'.$order->number, ['order_id' => $order->id]);

$wallets->balance($user)->toMajorString(); // "38.00"; reading creates nothing
$wallets->walletFor($user);                // lazily creates the wallet and its ledger account
$wallets->history($wallet);                // query of its ledger lines with balance_after, newest first
$user->wallet;                             // relation added by the module
```

`credit()` and `debit()` return the wallet's `LedgerLine` (with `balance_after` and its `entry`). Call them inside your own `DB::transaction` when the movement must succeed or fail with your own writes. Never write `wallets` or `ledger_*` any other way.

Exceptions (all render through the kit envelope): `InsufficientFunds` (422, `WALLET_INSUFFICIENT_FUNDS`), `ReferenceConflict` (409, same reference with another direction or amount), `BalanceLimitExceeded` (422). Bad amount or reference input throws `InvalidArgumentException` (a programmer error).

Events `WalletCredited` and `WalletDebited` carry the `Wallet` and the `LedgerLine`. They dispatch after the outermost commit, never on rollback, and only for a new movement (a replay fires nothing).

## Checks

- Locks, idempotency, append-only and balanced entries are the ledger's (see its README); `ledger:verify` checks entries.
- `wallet:verify-ledger` checks that each wallet points at its own `customer_credit` account (owner and currency), that no credit balance is negative, and that per currency the platform's `credit_issued` equals all credit outstanding. It catches raw SQL edits.
- Balance never goes negative; the maximum is `Money::MAX` minor units (checked before the lock: only a race at that ceiling could pass it).

## Tests

`modules/Wallet/tests`, including `WalletConformanceTest` (the ledger conformance checks). `WalletConcurrencyTest` is skipped on sqlite because an in-memory database cannot prove row locks; it has not been run by the author. Run it against MySQL before relying on the lock.

## Not in this module

Withdrawals, payouts, top-ups by card, transfers between users (all cash-like; see above), holds, expiring credit, per-day limits.
