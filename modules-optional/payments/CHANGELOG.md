# Changelog

## 0.12.0

- Migration files re-dated into the past, same order among all modules: `2026_12_16_000900` (add_gateway_fee_columns, was `2026_12_30_000100`); `2026_12_16_001100` (create_payment_chargebacks_table, was `2027_01_05_000100`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

Local testing of payments (2026-12-16, found by a tester). New projects only; no migration.

- **Fix: an empty `PAYMENTS_RETURN_URL` now falls back to `<APP_URL>/payments/return`.** `.env` holds `PAYMENTS_RETURN_URL=` (the installer writes the key empty) and `env('PAYMENTS_RETURN_URL', default)` returns `""` for a variable that is set but empty, so the default never applied and the stub payment's `redirect_url` came out as `?stub=...`. The config now uses `env(...) ?: <APP_URL>/payments/return` (a trailing slash on `APP_URL` is dropped; with no `APP_URL` either, `http://localhost`). Setting the variable still wins. Every other key in the module's config was checked: the rest are secrets and URLs read with a non-empty default or checked as blank by the drivers (`required()`), so an empty value already means "not set".
- **New `payments:stub-pay {payment} [--status=paid|authorized|failed]`**: marks a stub payment paid in local development by sending the app the stub gateway's signed webhook through `PaymentService::handleWebhook` (events and ledger postings run as for a real payment; repeating it changes nothing; payments of other drivers are refused). Registered only in the `local` and `testing` environments (`PaymentsServiceProvider::consoleCommands()`), refuses to run anywhere else, and has no route.
- Tests: new `ReturnUrlConfigTest` (6) and `StubPayCommandTest` (7: paid by id and by reference, repeat, failed and authorized, another driver and unknown payment refused, registered in local and testing, not registered and refused in production, staging and other environments).

## 0.11.1

Fix (2026-12-15, found in the first real client project). `PaymentsServiceProvider` extends the plain `ServiceProvider`, so `lang/ar.json` was never loaded and users got the English message whatever `Accept-Language` said (`PaymentsArabicTest` failed, 2 tests). `boot()` now calls `loadJsonTranslationsFrom(__DIR__.'/../lang')`. The 0.11.0 line "loaded by `ModuleServiceProvider`" was wrong for this module. No English text changed. New projects only.

## 0.11.0

Arabic and English messages (2026-12-14). Council: `docs/pieces/council/2026-12-13-arabic-text.md`. New projects only.

- Every message of the module has its Arabic line in `lang/ar.json` (67 lines), loaded by `ModuleServiceProvider`. The English sentence stays the key; the language comes from `Accept-Language`, then `APP_LOCALE`.
- Field names in validation errors: `StorePaymentRequest::attributes()` and the three admin dispute and refund forms name their fields (amount, currency, reference, destination and others).
- `NotSupported` from `GatewayManager` names the feature with a translated word (`Pay`, `Refund`, `Capture`, `Split`, `Charging a saved card`) instead of the raw enum value; the English for `charge_saved` changed from "Charge_saved is not supported..." to "Charging a saved card is not supported...". The default "This operation" is translated too.
- `:status` in "Only an authorized payment can be captured or voided" stays the API status value (`paid`, `pending`...), not a translated word.
- Tests: new `PaymentsArabicTest` (2).

## 0.10.0

Payments safety. New module versions serve new projects (no upgrade path).

- **Currency from the server only.** Payments use the project currency (`config('project.currency')`); the module's own `payments.currency` key is gone (`PAYMENTS_CURRENCY` stays only as an older name the core boot check compares with the project currency, and is no longer listed in `module.json`). `POST /client/payments` with another `currency` is refused with 422 ("Payments are in SAR only."); before, a request could choose any currency the gateway accepted. `PaymentService::create()` and `chargeSaved()` throw the new `Exceptions\CurrencyNotAllowed` (422 `PAYMENT_CURRENCY_INVALID`) for a `Money` in another currency, before any row or gateway call.
- **A create the gateway did not answer is kept, not deleted.** Before, `create()` deleted the row on any gateway error, although Tap may have made the charge. Now only a clear refusal (a 4xx `GatewayError`, `DriverUnavailable`, `NotSupported`) deletes it. A timeout, network error or 5xx keeps the row `pending` with `meta.create_in_doubt = true` (no new status: other modules treat an unknown status as finished), `Payment::isInDoubt()`, event `PaymentCreateInDoubt` after commit, and `create()` returns the payment instead of throwing. The client endpoint answers 503 `PAYMENT_IN_DOUBT` with `Retry-After: 60` (503 so the idempotency layer does not cache it and a retry with the same key reaches the service).
- New optional driver contract `Contracts\FindsCharges` (`findByReference`, `findCharge`; result `Support\FoundCharge`), implemented by Tap (`POST /v2/charges/list` filtered by `reference.transaction`, `GET /v2/charges/{id}`) and the stub (`meta.stub_create`: `timeout_created`, `timeout`, `refused`).
- `PaymentService::resolveInDoubt()`: looks the charge up and attaches it (gateway reference, redirect URL) when its amount, currency and reported destinations match, then applies its status. Used by `refresh()`, `payments:reconcile` (now also picks in-doubt rows and prints how many need a person) and a same-reference `create()` (never a second create call). A webhook for a charge with no row is matched by fetching the charge by its signed id (Tap does not sign `reference.transaction`). A mismatching or second charge is not attached: `meta.charges_to_review` and event `ChargeNeedsReview` (reason `mismatch` or `extra_charge`). Nothing found: failed only after `payments.in_doubt_fail_after_minutes` (new key, 90; above Tap's 60-minute maximum charge expiry). A driver without a lookup is never failed on a timer.
- **Tap fee: not reported by Tap.** No fee field in Tap's charge, list, webhook or payout JSON; only the Download Charges CSV has `fee`, `fee_vat`, `net_amount`. The kit does not estimate it: with Tap `gateway_fee` stays null and commission and receivable figures are before gateway fees. Written in the README (Gateway fees) with the Tap pages.
- Tests: new `PaymentCurrencyTest` (5) and `PaymentInDoubtTest` (14). `DriverRequestsTest`: the "no row left" test uses a 400 refusal (a 5xx now keeps the row). `SplitTest`: the KWD charge sets the project currency to KWD.

## 0.9.0

Provider debt paths (lead's answers 2026-12-13). New module versions serve new projects (no upgrade path).

**`PaymentLedger` changes** (for anyone else editing this class):

- `refund:{ref}:to:{destination}` (kind `payment.refund_split`) now posts **`earnings` debit** of the destination, not `provider_owes`. Tap takes a split refund back from the destination's wallet, so the old posting counted it twice (the provider lost the money and also owed it). A share an admin marks `borne: platform` still posts `provider_owes` (meta `owed_by_destination`).
- The no-split refund entry `refund:{ref}:platform` is now kind **`payment.sale_refund`** (was `payment.refund_split`), so commission no longer lists a platform sale refund as an unattributed commission credit.
- The split side of a refund moved to the public **`refundParts($payment, $refund)`** (also used for a dashboard refund whose split an admin posts later); `postRefunded` posts the head entry and calls it. The shared logic is the private `takeBack()` (refunds and chargebacks) and `takenBefore()` (running totals now count lost chargebacks too).
- New: `refundBorneByPlatform()` (key `refund:{ref}:borne:{destination}`, kind `payment.refund_borne`: `provider_owes` debit, `earnings` credit), `chargedBack()` (keys `chargeback:{ref}`, `:to:{destination}`, `:platform`, `:fee`; kinds `payment.chargeback`, `payment.chargeback_split`, `payment.sale_chargeback`, `payment.chargeback_fee`) and `chargebackWon()` (each entry but the fee posted back under `{key}:won`; kinds `payment.chargeback_won`, `payment.sale_chargeback_won`).
- New account type **`chargebacks`** (platform, debit-normal; constant `PaymentLedger::CHARGEBACKS`) and constant `PaymentLedger::BORNE_BY_PLATFORM`.

**Other changes:**

- **Chargebacks** (`Services\Chargebacks`, admin action; no gateway sends them to the kit yet): `record($payment, $reference, $amount, $feeMinor, ...)` and `won($chargeback)`. Each provider owes its own share (pro rata like a refund, or a given split), the platform's commission and VAT are reversed, the gateway's chargeback fee is the platform's. The same dispute reference records once (same payment and amount: the first record; otherwise 409 `PAYMENT_REFERENCE_CONFLICT`). New table `payment_chargebacks` and column `charged_back_amount` on `payments` and `payment_splits` (migration `2027_01_05_000100`); a charged-back amount is no longer refundable (`refundableMinor()` subtracts it). Events `ChargebackRecorded`, `ChargebackWon`.
- **Refund corrections** (`Services\RefundCorrections`): `postSplit($refund, $shares)` posts the split of a dashboard refund (each share `borne: provider|platform`; clears `meta.split_refund_unknown` once every refund has a split; the same split again posts nothing, another is 409 `PAYMENT_REFUND_SPLIT_KNOWN`) and `borneByPlatform($refund, $destination, ...)` turns a destination's refund share the gateway took from the platform into a debt.
- Admin endpoints (rbac.auto): `admin.payments.chargebacks.store`, `admin.payments.chargebacks.won`, `admin.payments.refunds.split`, `admin.payments.refunds.borne`.
- `PaymentService::refundSplit()` is public (chargebacks share an amount the same way) and counts charged-back amounts in what the platform has left.
- `PAYMENTS_FEES=provider` with `PAYMENTS_DRIVER=tap` is refused at boot (`GatewayManager::configErrors`): Tap takes its fee from the marketplace, so a provider fee would be a debt to collect.
- Tests: `ProviderDebtPathsTest` (each path), `ChargebackRaceTest` (MySQL only: the same dispute by eight admins posts once; chargebacks and refunds racing never take back more than was paid). `PaymentLedgerTest` asserts the earnings reversal. `cleanRaceTables()` also empties `payment_chargebacks`.

## 0.8.3

- `PAYMENTS_STUB_CHARGE` (config `payments.stub_charge`, default `paid`): a project can make the stub decline (or refuse, time out, stay pending) a saved-card charge from `.env`, no config edit. Stub only; the stub does not run in production. Listed in `module.json` and the README. Test: `SavedCardTest`.

## 0.8.2

- Stub webhook hands over the card: a signed `paid` event carries the fake Visa 4242 (`WebhookEvent::$card`, new optional field) and the service passes it to `apply()` like a fetched result, so over plain HTTP a project can save a card with the stub (before, only `fetchStatus` did, i.e. `payments:reconcile`). The card token now comes from the gateway reference, so a webhook and a later fetch give the same card, not two. Kept only when the payment asked to save it. Tests in `SavedCardTest`.

## 0.8.1

- Test fix: the race tests (`PaymentRaceTest`) committed ledger rows (a refund posts to the platform accounts) and their clean-up left them behind, so on MySQL the next transaction-wrapped test saw a leftover `sales` balance (-5000) and `SavedCardTest` "a sale with vat..." failed in the whole-suite run (it passed alone). `cleanRaceTables()` now also empties the ledger tables and `payment_splits`. No code change.

## 0.8.0

- Saved cards, `Feature::ChargeSaved` and the VAT-per-line platform sale (this version was written as 0.7.0 on a branch while main took 0.7.0 for fees; the two are joined here, so it is 0.8.0 on top of 0.7.1).
- **Saved cards** (new install option `saved-cards`, off by default, `"legal": true`: a plan file that turns it on lists `payments.saved-cards` under `acknowledged`). A customer who agrees (`save_card` and `consent` on `POST /client/payments`, or the `save_card` / `consent` options of `PaymentService::create()`) has the card of a paid payment saved: only the gateway's token (encrypted), the gateway customer id where needed, brand, last four digits, expiry, and when and under which wording version (`PAYMENTS_CARD_CONSENT_VERSION`) they agreed. Never a card number. New table `payment_cards` (migration `2026_12_16_000100`), model `PaymentCard`, `GET /client/payment-cards` and `DELETE /client/payment-cards/{card}` (422 `PAYMENT_CARD_NOT_ALLOWED` while the option is off).
- **`Feature::ChargeSaved`** (`charge_saved`) and `PaymentService::chargeSaved($card, $amount, $reference, ...)`: charges a saved card with the customer absent, once per reference. A declined or refused card is a `failed` payment (no exception; `PaymentFailed` fires); a 3-D Secure request or no answer leaves it `pending` (no answer: `meta.charge_in_doubt`, never charged again under the same reference). Stub, Tap and Moyasar implement it; the other drivers throw `NotSupported`. The app refuses to boot with `PAYMENTS_SAVED_CARDS=on` and another driver. Production refuses the feature until `<driver>:charge_saved` is in `PAYMENTS_TESTED` (check `payments-saved-cards`).
- **Sale with VAT:** a no-split payment whose `meta.sale = {vat_rate, net_minor}` adds up to its amount is posted as `sales` (price before VAT) and `vat_payable` (the VAT of the line), and a refund of it gives the VAT back on the running total (no residue after 50+50). Without the hint, or when it does not add up, the whole amount is `sales` as before. Used by subscriptions.
- Moyasar with `save_card` uses the Moyasar form (`credit_card.save_card`), not an invoice; Tap sends `save_card` on the charge. Both read the saved card from the paid payment.
- **Not an upgrade:** new module versions serve new projects. Tap and Moyasar saved-card calls are written from the public docs and checked with `Http::fake` only; run the README sandbox runbook before listing `charge_saved` in `PAYMENTS_TESTED`.
- Stub driver: `config('payments.stub_charge')` (default `paid`) lets another module's tests decline every saved-card charge; the payment's own `meta.stub_charge` wins.

## 0.7.1

- New optional contract `Contracts\ReportsSettlements` (`settlementReport($from, $to)`: what the gateway paid to each split destination in a window, net of refunds). The stub driver implements it with a fake report (the splits of the payments paid in the window, less refunded parts; `Cache::put('payments.stub.settlement_report', [...])` replaces it). Real drivers do not implement it yet, so the commission module reports "not supported" for them. Kept out of `GatewayDriver` so project-written drivers keep working. Used by the commission module (reconciliation).

## 0.7.0

- **Option `payments.fees`** (`PAYMENTS_FEES`: `platform` default, `provider`; boot refuses other values): the fee the gateway keeps is stored on the payment (`gateway_fee`, `gateway_fee_bearer`, migration `2026_12_30_000100`) and posted with the paid posting (`payment:{reference}:fee`: `gateway_fees` debit of the bearer, receivable credit). `provider` shares it over the destinations pro rata (largest remainder). A refund posts back the fee the gateway returned (`refund:{reference}:fee`, `payment_refunds.gateway_fee_returned`).
- `PaymentResult` gains `feeMinor` and `RefundResult` gains `feeReturnedMinor` (both optional, last argument). The stub reports a fake fee only when asked (`PAYMENTS_STUB_FEE_PERCENT`, or `meta.stub_fee` on a payment); the real drivers do not report one yet.
- No upgrade path: new versions serve new projects.

## 0.6.3

- **Reference width:** `payments.reference` and `payment_refunds.reference` are 191 characters (new migration `2026_12_14_000100`), the same limit as the ledger keys; they were 120, so a longer reference gave a 500 on MySQL. `PaymentService::create()` and `refund()` now refuse an empty or longer reference with `ReferenceTooLong` (422 `PAYMENT_REFERENCE_INVALID`) before any database or gateway call. No upgrade path: new versions serve new projects.

## 0.6.2

- New event `PaymentAuthorized` (same shape as `PaymentPaid`): fired once, when a payment first moves to `authorized` (`payments.capture=manual`), after commit; not on a repeat, not on a refused amount. Documented as a stable contract in the README. No `PaymentVoided`: a voided payment was authorized first, and no module needs a second event for the release.

## 0.6.1

- `module.json` marks the option `split` `"legal": true`: a plan file that turns it on must list `payments.split` under `acknowledged`. No code change.

## 0.6.0

- **Posts every money movement to the ledger** (new `depends`: `ledger`), inside the transaction of the status change: paid or captured (`payment:{reference}:paid`, per destination `...:paid:to:{destination}`, the platform's part `...:paid:platform`), refund succeeded (`refund:{reference}` plus the split part per destination and for the platform). Replays post nothing; a failing posting rolls the status back. See README "Ledger postings".
- Split payments: the platform's part is commission plus VAT on it (`VatLine::fromGross` at `project.vat_rate`, rule and rate recorded); a refund reverses it at the rate of the original posting. No split: the sale goes to the new account type `sales`.
- New table `payment_destinations` (migration `2026_12_11_000100`), the ledger owner of a split destination, optionally linked to the project's seller model; morph alias `payment_destination`.
- A dashboard refund on a split payment posts only the known part and leaves `refunds` open (`meta.split_unknown`).
- Partial refunds of the platform's part round on the running total (cumulative VAT), so the reversals add back to exactly the original commission and VAT; no residue after 50+50 or 33+33+34.
- First use of a destination: after the unique violation the row is read back with a locking read (a plain read in the outer transaction missed the other's committed row on MySQL). The same fix in the ledger's first-use account creation (separate commit).
- The status-changing transactions (`apply`, the webhook, refund settling) retry up to three times: two first postings can deadlock on MySQL while creating the same account.
- New MySQL race test `PaymentDestinationRaceTest`.
- Not posted: gateway fees and settlement (a later module).
- **Not an upgrade:** payments made before 0.6.0 have no postings. New module versions serve new projects. Install the ledger first (`asas new` resolves it from `depends`).

## 0.5.1

- Fix: a pro rata split refund was refused when the platform had less left than the rounding (always with no commission, e.g. 0.33 of a 50/50 split). The platform now takes the rounding only up to what it has left; the rest goes to the destinations, largest remainder first.
- Fix: a refund Tap answered `INITIATED` or `PENDING` stayed pending forever and blocked further refunds. New optional driver method `fetchRefund()`; Tap looks the refund up (`GET /refunds/{id}`) and `payments:resolve-refund` uses it before the payment's refunded total.
- `payments:resolve-refund <id> --succeeded|--failed` settles by hand a pending refund nothing can look up, after checking the gateway dashboard.
- A refund made in the gateway dashboard on a split payment logs a warning and sets `meta.split_refund_unknown`; a refund with no platform part is always allowed afterwards.
- README: known limits.
- **Upgrading from 0.5.0:** nothing to migrate. A custom driver that implements `GatewayDriver` directly adds `fetchRefund()` (return null); drivers extending `AbstractDriver` get it.

## 0.5.0

- **Install option `split`** (`PAYMENTS_SPLIT`, `off` | `on`, default `off`): marketplace payments paid out by the gateway to each destination; the app never holds sellers' money. Tap only: any other driver is refused at boot with the reason (Moyasar: payouts only; HyperPay: no split until confirmed).
- `PaymentService::create(..., ?array $split)`: `[['destination' => id, 'amount' => Money], ...]`, the rest is the platform's commission. Required with split on (`[]` = platform only), refused with split off; parts over the amount, duplicates, zero or negative parts and another currency are refused (`InvalidSplit`, 422). The same reference with another split is a `ReferenceConflict`.
- New table `payment_splits` and column `payment_refunds.splits` (migration `2026_12_09_100004`). Split rows are written with the payment and removed with it when the gateway refuses the charge.
- Refunds of a split payment take back pro rata (rounded down, the rounding stays with the platform; the last refund empties every destination), or as `refund(..., $split)` says. `payment_splits.refunded_amount` moves when the refund succeeds.
- Tap: charges carry `destinations`; **refunds** (`POST /refunds`, with the destinations' shares). Production gate `tap:split` (and `tap:refund`).
- Stub driver supports split for local runs.
- **Upgrading from 0.4.0:** migrate. Nothing changes with split off. A custom driver that splits adds `split` to `FEATURES`.

## 0.4.0

- **Install option `capture`** (`PAYMENTS_CAPTURE`, `auto` | `manual`, default `auto`). Manual: the payment is authorized only; `PaymentService::capture()` takes it, `void()` releases it. Full amount only.
- Moyasar manual capture uses the Moyasar form and the payments API (`GET /payments/{id}`, `/capture`, `/void`); the response's `client` block configures the form. New env `MOYASAR_PUBLISHABLE_KEY`. Moyasar webhooks now also find a payment by the payment id (`data.id`) when there is no invoice id.
- A driver that cannot capture is refused at boot and at create time (`PaymentsMisconfigured`). `check:production` warns about mada and stcpay with manual capture.
- `PAYMENTS_METHODS` (runtime config, default `card,mada,applepay`).
- `payments:reconcile` also re-fetches authorized payments.
- Contract: `GatewayDriver::capture()` and `void()`; drivers list their features in `FEATURES`.
- **Upgrading from 0.3.0:** nothing to migrate. A custom driver must add `capture()` and `void()` (extending `AbstractDriver` gives `NotSupported`) and a `FEATURES` constant.

## 0.3.0

- **Refunds**, always on: `PaymentService::refund($payment, $reference, ?Money $amount, ?$reason)`, full or partial, idempotent by reference, one at a time per payment, reserved under the row lock, gateway called outside the transaction. New table `payment_refunds` and column `payments.refunded_amount` (migration `2026_12_09_100003`). Moyasar and the stub implement it.
- In-doubt refunds (no answer, 5xx) stay `pending`, fire `RefundInDoubt`, and are settled by the new `payments:resolve-refund` from the gateway's refunded total. Event `PaymentRefunded` after commit.
- Refunds made in the gateway dashboard are recorded (`source = gateway`) when a webhook or fetch reports more refunded than we know.
- New statuses `authorized`, `voided`, `partially_refunded`. Moyasar maps `authorized`, `captured` and `voided`.
- `GatewayDriver` contract: new `supports(Feature)`, and `refund(Payment, PaymentRefund): RefundResult` replaces `refund(Payment, ?int)`. `PaymentResult` takes an optional `refundedMinor`. `GatewayError` carries the gateway's HTTP status (`inDoubt()`).
- Production gate per driver and feature: `PAYMENTS_TESTED=moyasar:pay,moyasar:refund`. `MOYASAR_TESTED=true` style flags still count for `pay`.
- **Upgrading from 0.2.0:** migrate. Code that compares the status with `refunded` should also handle `partially_refunded`; code that treats any non-pending status as paid must not count `authorized` or `voided`. A custom driver must add `supports()` and the new `refund()` signature. Add `<driver>:refund` to `PAYMENTS_TESTED` after a sandbox refund.

## 0.2.0

- **Webhook claim model.** `payment_events` gets `status` (`received`, `processing`, `processed`, `failed`), `error` and `updated_at` (migration `2026_12_09_100002`; old rows become `processed`). A delivery claims its event with one atomic update. Before, the event row was written in the same transaction as the payment, so a delivery that found the gateway still pending was answered `duplicate` forever after; now a pending or failed event stays re-runnable and the next delivery settles it.
- A delivery whose event another worker is processing answers **409** (`in_flight`), so the gateway retries. A `processing` claim older than `payments.webhook_stale_seconds` (300) is reclaimed.
- MySQL race tests with real parallel processes (`PaymentRaceTest`, skipped on SQLite): concurrent deliveries, the payment row lock, webhooks against reconcile.
- **Upgrading from 0.1.3:** migrate. No other change.


## 0.1.3

- **Security fix.** Webhook payloads were stored whole in `payment_events.payload`, and Moyasar's body carries the webhook `secret_token`, so the secret was written to the database. Payloads are now stripped before they are stored (`Support\PayloadScrubber`, lists in `config('payments.scrub')`): webhook secrets, personal-data blocks (`customer`, `billing`, `shipping`, `card`, `source`, `name`) and any key ending in a personal field (`email`, `phone`, `mobile`, `iban` ...). Gateway error details are masked the same way.
- New `payments:scrub-webhook-secrets`; the migration `2026_12_09_100001` runs it once, so `php artisan migrate` cleans rows stored before.
- **Upgrading from 0.1.2:** migrate, then **rotate the Moyasar webhook secret** (dashboard and `MOYASAR_WEBHOOK_SECRET`): the old value may still sit in database backups and logs.


## 0.1.2

- Needs the identity module (`depends`): it keeps a key to `users` or uses the User model. Tests skip when identity is absent.

## 0.1.1

- Client and admin routes load through the route groups; absent, not broken, without accounts or admin. The webhook route is unchanged.
- Admin tests skip when the admin module is not installed.

## 0.1.0

- First release: `payments` and append-only `payment_events`, `GatewayDriver` interface, `GatewayManager`, drivers `stub`, `moyasar`, `tap`, `hyperpay`, `paytabs`, `stripe` (Laravel `Http` only).
- Webhook endpoint with per-driver signature check, replay safety by unique (driver, event id) and a confirming re-fetch; `PaymentPaid` and `PaymentFailed` after commit, new transitions only.
- Client create/show, admin list, `payments:reconcile`.
- Drivers are verified with `Http::fake` only, never against a live sandbox.
