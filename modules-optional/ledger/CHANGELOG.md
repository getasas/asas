# Changelog

## 0.2.0

Arabic and English messages (2026-12-14). Council: `docs/pieces/council/2026-12-13-arabic-text.md`. New projects only.

- The three messages of the module (already reversed, reference conflict, insufficient balance) have their Arabic lines in `lang/ar.json`, loaded by `ModuleServiceProvider`. The English sentence stays the key; the language comes from `Accept-Language`, then `APP_LOCALE`.
- No English text changed. Developer errors (`InvalidArgumentException`, `LogicException`) stay English: they never reach a client.
- No Arabic test: the module has no endpoint; its messages reach a client through the modules that call it.

## 0.1.1

- Fix: an account created concurrently is read back with a locking read (inside a caller's transaction a plain read used the REPEATABLE READ snapshot and missed the row the other transaction just committed).

## 0.1.0

- First release (council 2026-12-09-foundation-build): `ledger_accounts`, `ledger_entries`, `ledger_lines`; `Ledger::post()` and `reverse()`; frozen account types plus `AccountType::register()`; rounding rules `rate_part_half_up` and `remainder_to_first` (`Allocator`), per-line VAT (`VatLine`); `ledger:verify`; the `LedgerConformance` test trait.
- Head review fix (before the first merge, so still 0.1.0): under MySQL's REPEATABLE READ, a posting that waited for the account locks read a stale snapshot, so two debits that together overdraw both passed and a same-key posting threw a unique violation instead of replaying. Now `ledger_accounts.balance_minor` is kept by `post()` under the row lock and the overdraft check reads it from the locked row; the entry is inserted before the check, so a same-key posting that committed meanwhile is found (unique violation, then a locking read) and replayed. No locking read on a missing key (its gap lock would deadlock unrelated postings). `ledger:verify` also checks stored balances against the lines. `RunsParallelWorkers` test helper; race tests that fail without the fix.
