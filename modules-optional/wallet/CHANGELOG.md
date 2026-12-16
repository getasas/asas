# Changelog

## 0.3.1

Fix (2026-12-15). Same defect as payments 0.11.1: `WalletServiceProvider` extends the plain `ServiceProvider` and never loaded `lang/ar.json`. `boot()` now loads it with `loadJsonTranslationsFrom`. No English text changed. New projects only.

## 0.3.0

Arabic and English messages (2026-12-14). Council: `docs/pieces/council/2026-12-13-arabic-text.md`. New projects only.

- Every message of the module has its Arabic line in `lang/ar.json` (8 lines), loaded by `ModuleServiceProvider`. The English sentence stays the key; the language comes from `Accept-Language`, then `APP_LOCALE`.
- Field names in validation errors: `AdjustWalletRequest::attributes()` (amount, direction, reason).
- No English text changed.
- Tests: new `WalletArabicTest` (1). Written, not run.

## 0.2.1

- `module.json` marks the module `"legal": true`: a plan file that installs it must list `wallet` under `acknowledged` (a cash balance can need a SAMA licence). No code change.

## 0.2.0

**Not an upgrade for 0.1 projects.** Fresh migrations only; no data migration from 0.1 is provided. A project on 0.1 stays on 0.1.

- On the ledger: a wallet is an owner morph plus one `customer_credit` ledger account; every movement is a ledger entry against the platform's `credit_issued`. `wallet_transactions` and `wallets.balance` are gone; balances are sums of ledger lines.
- Any model can own a wallet (`owner_type`, `owner_id`); the unique `user_id` is dropped. One wallet per owner and currency.
- Non-cash credit only, never withdrawn (README explains why: a cash balance can need a SAMA licence).
- Currency is the project currency (`config('project.currency')`); `WALLET_CURRENCY` and `config('wallet.currency')` are no longer the source (the env key is still a fallback in `config/project.php`).
- `credit()` and `debit()` take any saved model and return the wallet's `LedgerLine`; events carry `Wallet` and `LedgerLine`. Client and admin endpoints keep their response shape.
- `wallet:verify-ledger` checks wallets against the ledger (own account, no negative credit, platform mirror equals credit outstanding).
- Depends on `ledger`; passes the ledger conformance trait.
- The MySQL-only concurrency test skips before the app boots, so it no longer leaves later sqlite tests without tables when it runs first.

## 0.1.3

- Needs the identity module (`depends`): it keeps a key to `users` or uses the User model. Tests skip when identity is absent.

## 0.1.2

- Client and admin routes load through the route groups; absent, not broken, without accounts or admin.
- Admin tests skip when the admin module is not installed.

## 0.1.1

- The `wallet` relation is registered through `UserRelations`, so core code can tell it exists (the admin user view loads it only then).

## 0.1.0

- First release: `wallets` and append-only `wallet_transactions`, `WalletService` (walletFor, credit, debit, balance), idempotent by reference, overdraft refused, events after commit.
- Client read endpoints, admin adjust (Idempotency-Key required), `wallet:verify-ledger`.
