# Payments module (`kit/payments` 0.12.0)

Online payments through one swappable gateway driver. Money is an integer in minor units (halalas, cents, fils); no float is stored. Core code is not edited: the module registers itself through Composer package discovery. It does **not** depend on the wallet module.

**Verified: Http::fake only.** Every driver was written from public API documentation and exercised with `Http::fake` (request shape, signature good and bad, status mapping). None has been run against a live or sandbox gateway. In production a real driver is refused until you set its `*_TESTED=true` flag, which you do only after a sandbox payment and a real webhook went through it (see "Going live").

## Install

`asas new <name> --module payments` copies this folder to `backend/modules/Payments`, adds the path repository and runs `composer require kit/payments:@dev`. By hand:

1. Copy to `backend/modules/Payments`.
2. In `composer.json` add `{"type": "path", "url": "modules/Payments", "options": {"symlink": true}}` to `repositories`, then `composer require kit/payments:@dev`.
3. Add `<directory>modules/*/tests</directory>` to a testsuite in `phpunit.xml`.
4. `php artisan migrate`, then `php artisan permissions:sync` (creates `admin.payments.index`).
5. Schedule `payments:reconcile` every 5 to 15 minutes and alert on a non-zero exit.
6. Give the gateway your webhook URL: `https://<host>/api/v1/webhooks/payments/<driver>`.

Needs the core `App\Support\Money`, `App\Core\Exceptions\DomainException` and the `idempotency` middleware alias.

## Choosing the gateway

`PAYMENTS_DRIVER` selects the active driver (`stub`, `moyasar`, `tap`, `hyperpay`, `paytabs`, `stripe`; default `stub`). The webhook route accepts any configured driver by name, so you can switch gateways without losing late webhooks of the old one.

| Env | Meaning |
|---|---|
| `PAYMENTS_DRIVER` | active driver, default `stub` |
| `PAYMENTS_RETURN_URL` | where the customer returns after paying; never taken from the client. Unset or empty (the installer writes `PAYMENTS_RETURN_URL=`) means `<APP_URL>/payments/return` |
| `PAYMENTS_CAPTURE` | install option `auto` (default) or `manual`; see Manual capture |
| `PAYMENTS_METHODS` | methods offered, default `card,mada,applepay` (`stcpay` too); runtime config, enable them in the gateway dashboard as well |
| `PAYMENTS_SPLIT` | install option `off` (default) or `on` (marketplace, Tap only); see Split payments |
| `PAYMENTS_SAVED_CARDS` | install option `off` (default) or `on` (a customer who agrees can have a card saved and charged later; legal; stub, Tap, Moyasar); see Saved cards |
| `PAYMENTS_STUB_CHARGE` | stub driver only: what a saved-card charge answers, `paid` (default) \| `declined` \| `pending` \| `refused` \| `timeout`. Lets a project see a refused renewal without editing config. The stub does not run in production, so the key does nothing there; a payment's own `meta.stub_charge` wins |
| `PAYMENTS_CARD_CONSENT_VERSION` | name of the consent wording, stored with each card, default `1` |
| `PAYMENTS_FEES` | install option `platform` (default) or `provider`: who bears the fee the gateway keeps; see Gateway fees |
| `PAYMENTS_TESTED` | production gate per driver and feature, e.g. `moyasar:pay,moyasar:refund` (see Going live) |

**Currency.** Payments are in the project currency only (`config('project.currency')`, `PROJECT_CURRENCY`; Saudi Arabia: `SAR`). There is no payments currency of its own: the older `PAYMENTS_CURRENCY` is read only by the core's boot check, which refuses a value that differs from the project currency. The server sets the currency: `POST /client/payments` with another `currency` is refused (422, "Payments are in SAR only."), and `PaymentService::create()` and `chargeSaved()` throw `CurrencyNotAllowed` (422 `PAYMENT_CURRENCY_INVALID`) for a `Money` in another currency, before any row is written or the gateway is called.

What each driver can do beyond paying (`Drivers\*::FEATURES`): `moyasar` refunds, captures and charges saved cards; `tap` refunds, splits and charges saved cards; `stub` does all of it; `hyperpay`, `paytabs`, `stripe` pay only (the rest throws `NotSupported`).

### Split payments (`PAYMENTS_SPLIT=on`)

For a marketplace: each payment says which part goes to which seller, and **the gateway pays each seller directly**. The app never holds a seller's money (no wallet balance, no payout from the platform account).

- **Tap only.** Any other driver is **refused at boot** with the reason: Moyasar offers payouts only, which means the money lands in the platform account first; HyperPay gets no split until HyperPay confirms one (docs or sales); PayTabs and Stripe have none in the kit.
- **Destination** = the seller's id at Tap (a Tap Marketplace sub-merchant, created in the Tap dashboard or with `POST /v2/business`). Ids differ between Tap accounts and between test and live mode. The kit stores no seller-to-destination mapping: the project keeps it on its own seller model.
- **Commission is the remainder.** The split lists the sellers' parts; what is left of the amount stays with the platform. It is the gross commission: Tap's fees and VAT are not modelled (see "Tap reports no fee" under Gateway fees).

```php
// 100.00 SAR: seller A gets 33.33, seller B 50.00, the platform keeps 16.67
$payment = app(PaymentService::class)->create(Money::ofMinor(10000, 'SAR'), 'order-'.$order->id, $user, $order, [], [
    ['destination' => $sellerA->tap_destination_id, 'amount' => Money::ofMinor(3333, 'SAR')],
    ['destination' => $sellerB->tap_destination_id, 'amount' => Money::ofMinor(5000, 'SAR')],
]);
```

- With split on, **every payment needs a split**; `[]` says it is all the platform's. A missing split is refused (`InvalidSplit`, 422), so the generic `POST /client/payments` endpoint cannot start a payment: the project's own checkout computes the split and calls `create()`.
- Refused: parts over the amount, a destination twice, a zero or negative part, another currency.
- The split is stored in `payment_splits` with the payment, before Tap is called. If Tap refuses the charge (a 4xx answer), both are removed and the reference can be retried; if Tap does not answer, both stay (in doubt, see "When the gateway does not answer"). **Frozen:** the same reference with another split is a `ReferenceConflict`.
- **Refunds** take back from the sellers pro rata: each seller's share is rounded down in minor units and the platform takes the rounding, but only up to what it has left; the rest of the rounding goes to the sellers (largest remainder first), so the shares always add up to the refund. With no commission, a refund of 0.33 on a 50/50 split takes 0.17 and 0.16. A refund that empties the payment takes back all each seller has left. Pass a split to `refund(..., $split)` to choose otherwise (each seller at most what it has left; the rest is the platform's part). The platform's part may never be more than the platform has left; a refund with no platform part is always allowed. The refund sends the same destinations to Tap, and `payment_splits.refunded_amount` moves only when the refund succeeds.
- **A refund made in the Tap dashboard** on a split payment is recorded without a split (the app cannot know how Tap took it back) and counted against the platform. The service logs a warning and sets `meta.split_refund_unknown`: check the destinations in the Tap dashboard, and pass an explicit split to every later refund of that payment.
- Capture is not available with split (Tap has no capture in the kit).
- Production: `PAYMENTS_TESTED` must list `tap:split` (and `tap:pay`, `tap:refund`). **The HTTP fakes only prove our reading of Tap's docs; the first live Tap charge with destinations is the real test.**
- The ledger posts from these rows: see "Ledger postings" below.

### Manual capture (`PAYMENTS_CAPTURE=manual`)

The customer's payment is only **authorized** (money held); the app takes it later with `PaymentService::capture($payment)` or releases it with `void($payment)` (for example when an order ships or is cancelled). The payment goes `pending -> authorized -> paid | voided`; `PaymentPaid` fires only on capture. Capture is full-amount only.

- A driver that cannot capture is **refused at boot** (`PaymentsMisconfigured`, so the installer's first `artisan` run fails with the reason) and before every new payment. It is never silently auto-captured.
- Moyasar: invoices cannot authorize only, so with manual capture no call is made at create time. The response's `client` block is the config for the Moyasar form (`publishable_api_key` from `MOYASAR_PUBLISHABLE_KEY`, `given_id`, `amount`, `methods`, `credit_card.manual`, `apple_pay.manual`, `metadata`); the form creates the payment with our `given_id`, which is our gateway reference. stcpay has no authorize-only mode and is left out. **Not yet checked against the sandbox:** that the form passes `given_id` through.
- A capture or void that is refused or gets no answer is checked against the gateway's status before the error rises, so a capture that happened is recorded and never sent twice blindly.
- Authorizations expire at the gateway (mada sooner). `payments:reconcile` also re-fetches authorized payments, so expired or dashboard-voided ones settle. `check:production` warns about mada and stcpay with manual capture.

Per driver (all keys come only from env, never from the request):

| Driver | Env | Notes |
|---|---|---|
| `stub` | none | development and tests only. **Refuses to run when `app()->isProduction()`.** Webhook signed with HMAC-SHA256 of the body using `APP_KEY`, header `x-stub-signature`. Set `meta.stub_status` on a payment to simulate a result for `payments:reconcile`. A signed `paid` webhook also hands over the fake Visa 4242 card, kept when the payment asked to save it. `PAYMENTS_STUB_CHARGE` sets the answer to a saved-card charge. In local development, `php artisan payments:stub-pay <payment>` marks a stub payment as paid (see "Marking a stub payment paid"). |
| `moyasar` | `MOYASAR_SECRET_KEY`, `MOYASAR_WEBHOOK_SECRET`, `MOYASAR_PUBLISHABLE_KEY` (manual capture) | Hosted invoice (or the Moyasar form with manual capture), Basic auth, minor units. Webhook trusted only if its `secret_token` equals the secret you configured in the Moyasar dashboard. |
| `tap` | `TAP_SECRET_KEY`, `TAP_TESTED` | Charge with redirect, Bearer, major-unit amounts. Webhook checked with the `hashstring` header (HMAC-SHA256 with the secret key). Refunds (`POST /refunds`) and split `destinations`. Tap often answers a refund `INITIATED` or `PENDING`: `payments:resolve-refund` looks it up (`GET /refunds/{id}`) until it is `REFUNDED` or refused. |
| `hyperpay` | `HYPERPAY_BASE_URL` (test host by default), `HYPERPAY_ACCESS_TOKEN`, `HYPERPAY_ENTITY_ID`, `HYPERPAY_WEBHOOK_KEY`, `HYPERPAY_TESTED` | COPYandPAY: create returns a checkout id, no redirect URL. The response exposes `client.checkout_id` and `client.widget_script` for the app to render the form. Webhook is AES-256-GCM encrypted; a body that fails authentication is rejected. |
| `paytabs` | `PAYTABS_BASE_URL` (region host, default `https://secure.paytabs.sa`), `PAYTABS_PROFILE_ID`, `PAYTABS_SERVER_KEY`, `PAYTABS_TESTED` | Hosted page. Webhook checked with the `signature` header (HMAC-SHA256 of the raw body). |
| `stripe` | `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_TESTED` | Checkout Session, form-encoded, minor units. `Stripe-Signature` checked with a 300 s tolerance. Three-decimal currencies (KWD, BHD, OMR) need amounts that are a multiple of 10 minor units at Stripe. |

Adding a gateway: write a class extending `Drivers\AbstractDriver`, add it to `GatewayManager::DRIVERS` and `config/payments.php`, and add a signature test. A driver ships only with a webhook-verification test.

### Saved cards (`PAYMENTS_SAVED_CARDS=on`)

For payments the customer is not present at: automatic subscription renewal, later instalments. **Off by default and legal:** charging a person who is not there needs their recorded consent, so a plan file that turns it on lists `payments.saved-cards` under `acknowledged`. Stub, Tap and Moyasar only; any other driver is refused at boot with the reason.

- **Saving.** `POST /client/payments` with `save_card: true` and `consent: true` (the customer saw the wording named by `PAYMENTS_CARD_CONSENT_VERSION` and agreed), or `create(..., ['save_card' => true, 'consent' => true])`. When that payment is paid, the card is kept: the gateway's **token** (encrypted at rest, never in an API answer or a log), the gateway's customer id where it needs one (Tap), brand, last four digits, expiry, and the consent time and wording version. **Never a card number or security code**: they go from the customer's device to the gateway. Moyasar saves through its form (`credit_card.save_card` in the `client` config), Tap with `save_card` on the charge.
- **Listing and deleting.** `GET /client/payment-cards`, `DELETE /client/payment-cards/{card}`: the customer's own cards only. Deleting forgets the token here; remove the card at the gateway too if it keeps one.
- **Charging.** `PaymentService::chargeSaved($card, Money, $reference, $payable, $options, $split)`. One reference, one charge: the same reference returns the same payment. The answer is a `Payment`: `paid`, `failed` (declined or refused; `PaymentFailed` fires) or `pending` (the bank wants the customer, for example 3-D Secure, or the gateway did not answer: then `meta.charge_in_doubt` is true and the payment has no gateway reference, so look at the gateway before charging again under a new reference). An expired card is refused before anything is created (`PAYMENT_CARD_EXPIRED`).
- **Sale with VAT.** Pass `meta: ['sale' => ['vat_rate' => '15', 'net_minor' => 10000]]` when the amount is a platform sale of 100.00 plus VAT: the ledger posts `sales` 100.00 and `vat_payable` 15.00 (VAT of the line, rounded half up) instead of 115.00 to `sales`, and a refund gives the VAT back on the running total. A hint that does not add up to the amount is ignored (the whole amount is sales).
- **Going live.** List `<driver>:charge_saved` in `PAYMENTS_TESTED` only after a sandbox run: pay with `save_card`, check the card appears, charge it. **The Tap and Moyasar calls (token from a saved card, `3ds: false`, `customer_initiated: false`, `given_id` from the reference) are written from the public docs and checked with `Http::fake` only.** Expect to adjust them in the first sandbox run.

## Endpoints

| Method and path | Route name | Notes |
|---|---|---|
| `POST /api/v1/client/payments` | `client.payments.store` | header `Idempotency-Key` required; body `amount` (minor, integer) or `amount_major` (decimal string), optional `currency` (must be the project currency, 422 otherwise), `description`. Returns 201 with `redirect_url` (or `client` data for HyperPay). When the gateway did not answer: **503** `PAYMENT_IN_DOUBT` with `payment_id`, `retry_after` and a `Retry-After: 60` header; send the same request with the same `Idempotency-Key` again later (503 is not cached by the idempotency layer, so the retry looks the charge up and answers 201 once it is found) |
| `GET /api/v1/client/payments/{payment}` | `client.payments.show` | owner only, 404 otherwise |
| `GET /api/v1/admin/payments` | `admin.payments.index` | `rbac.auto`; filters `status`, `driver`, `user_id`; `page`, `per_page` |
| `POST /api/v1/admin/payments/{payment}/chargebacks` | `admin.payments.chargebacks.store` | a dispute the platform lost; body `reference` (the gateway's dispute id), optional `amount` (minor; default all that is left), `fee`, `reason`, `split` `[{destination, amount}]`. 201; the same reference again returns the first record, another amount is 409 |
| `POST /api/v1/admin/payment-chargebacks/{chargeback}/won` | `admin.payments.chargebacks.won` | the platform won the dispute later; safe twice |
| `POST /api/v1/admin/payment-refunds/{refund}/split` | `admin.payments.refunds.split` | the split of a refund made in the gateway dashboard: `shares` `[{destination, amount, borne: provider|platform}]` |
| `POST /api/v1/admin/payment-refunds/{refund}/borne-by-platform` | `admin.payments.refunds.borne` | a destination's refund share the gateway took from the platform: `destination`, `reference`, optional `amount`, `note` |
| `POST /api/v1/webhooks/payments/{driver}` | `webhooks.payments` | no auth, signature verified, throttled; not a permission |

The generic create endpoint lets the user choose the amount, which is right for a top-up. For an order, do not expose it: call `PaymentService::create()` from your own controller with the amount **you** computed server-side and the order as `$payable`.

## Ledger postings

Payments depends on the `ledger` module and posts **every money movement** to it, so the books say who earned, owes and was paid what. The platform holds no users' money: these are records reconciled against the gateway, not balances. The posting runs **inside the same database transaction** as the status change: a payment is never paid and unrecorded. If a posting fails, the status change rolls back, the webhook answers an error and the gateway delivers again; the ledger's idempotency key makes that retry safe. Events still fire after commit.

Keys use our own references (the merchant reference we send to the gateway, which it echoes back), so a replayed webhook or reconcile posts nothing; the gateway ids are kept in the entry's `meta`. A key longer than 191 characters is cut and ends with the hash of the whole.

| Event | Key | Lines |
|---|---|---|
| Paid or captured, no split | `payment:{reference}:paid` | receivable debit; `sales` credit (platform) |
| Paid, split on, per destination | `payment:{reference}:paid:to:{destination}` | receivable debit; `earnings` credit (the destination) |
| Paid, split on, the platform's rest | `payment:{reference}:paid:platform` | receivable debit; `commission` credit (net) and `vat_payable` credit |
| Refund succeeded | `refund:{reference}` | `refunds` debit; receivable credit (the whole refund) |
| Refund, no split | `refund:{reference}:platform` (kind `payment.sale_refund`) | `sales` debit; `refunds` credit |
| Refund, per destination | `refund:{reference}:to:{destination}` (kind `payment.refund_split`) | `earnings` debit (the destination: the gateway took it back from its wallet); `refunds` credit. A share marked `borne: platform`: `provider_owes` debit instead |
| Refund, the platform's part | `refund:{reference}:platform` (kind `payment.refund_split`) | `commission` debit (net) and `vat_payable` debit; `refunds` credit |
| Refund share the platform bore (admin) | `refund:{reference}:borne:{destination}` | `provider_owes` debit; `earnings` credit (the destination keeps it and owes it) |
| Chargeback (admin) | `chargeback:{reference}` | `chargebacks` debit; receivable credit |
| Chargeback, per destination / platform's part / no split | `chargeback:{reference}:to:{destination}`, `:platform` | `provider_owes` debit of the destination (its own share); the platform's part reverses `commission` and `vat_payable`; no split reverses `sales` and its VAT; `chargebacks` credit |
| Chargeback fee | `chargeback:{reference}:fee` | `gateway_fees` debit (platform); receivable credit |
| Dispute won | `{chargeback key}:won` | each chargeback entry posted back, line for line; the fee stays |
| Gateway fee reported | `payment:{reference}:fee` | `gateway_fees` debit (the bearer: platform, or each destination); receivable credit |
| Fee returned with a refund | `refund:{reference}:fee` | receivable debit; `gateway_fees` credit (the same bearers) |

- **Commission and VAT.** The split lists the destinations' shares; what is left of the payment is the platform's gross part: its commission plus 15% VAT on it (the commission rate is before VAT, the VAT comes out of the provider's share). The part is split with `VatLine::fromGross` at `config('project.vat_rate')` and rounded half-up; the entry records the rule (`rate_part_half_up`) and the rate. A refund reverses the platform's part at **the rate the payment was posted with**, so a later rate change never re-states past records. Rate `0`: all of it is commission.
- **No split** (split off, or a split of `[]`): the platform is the seller and the sale goes to `sales`, a type this module registers (credit-normal). `commission` stays what it means: a cut taken from a seller.
- **Destinations as owners.** The ledger's owners are models, so each destination is a row in `payment_destinations` (unique per driver and destination id, morph alias `payment_destination`), created on first use. Link it to the project's seller model whenever you like: `PaymentDestination::query()->where(...)->first()->linkTo($seller)`. The ledger keeps pointing at the same row, so linking later reposts nothing.
- **Gateway figures.** The destinations' shares are the ones sent to the gateway and the gateway pays exactly those, so they are recorded as they are; no `Allocator` is involved. If a gateway one day reports different figures, record those.
- **Dashboard refund on a split payment** (`meta.split_refund_unknown`): only `refund:{reference}` is posted (refunds debit, receivable credit, entry `meta.split_unknown = true`). The split side is **not** guessed: `refunds` keeps an open balance, which is the visible sign that someone has to post the split. Once the admin knows from the gateway dashboard who bore each share, they post it with `admin.payments.refunds.split` (`RefundCorrections::postSplit`): the entries above are posted, `payment_splits.refunded_amount` is set and the flag is cleared.
- **Provider debts** come only from a chargeback, a refund share the platform bore, and (with the providers module) what the admin records; a split refund is an earnings reversal, never a debt too. Tap's behaviour for a refund after the destination was paid out, and for a dashboard refund, is not documented, so the admin records it; no Tap chargeback webhook is read yet. Not checked against a real Tap sandbox.
- **Chargebacks** (`Chargebacks::record`, admin): each provider owes its own share, the platform loses its commission and the VAT on it (a credit note in the commission module), the gateway's chargeback fee is the platform's. The charged-back amount is no longer refundable. A dispute won later posts it all back but the fee.
- **Nothing is posted** for a payment that is pending, authorized, failed or voided, or for a refund that is pending or failed.
- **Gateway fees** (`PAYMENTS_FEES`, install option). When the gateway reports the fee of a payment (`PaymentResult::$feeMinor`; the stub reports a fee only when `PAYMENTS_STUB_FEE_PERCENT` is set (default 0, so other modules' tests keep exact totals), or per payment with `meta.stub_fee` in minor units) it is stored on the payment (`gateway_fee`) with who bears it (`gateway_fee_bearer`) and posted in the same transaction as the paid posting: `gateway_fees` debit of the bearer, receivable credit (the gateway pays us the amount minus the fee).
  - `platform` (default): the platform bears it, out of its commission. `provider`: shared over the destinations pro rata to their parts, largest remainder first, ties by destination id; a payment with no split has no provider, so the platform bears it (and the payment says so). The bearer is recorded per payment, so changing the option later re-states nothing. Not a `legal` option, but the platform's terms for providers must say it before `provider` goes live. `provider` is refused at boot with Tap: Tap takes its fee from the marketplace, so the provider's part would be a debt to collect by hand.
  - A refund posts back the part the gateway returned (`RefundResult::$feeReturnedMinor`, stored as `payment_refunds.gateway_fee_returned`) to the same bearers in the same proportion, never more than the fee. A gateway that keeps its fee on refund (Stripe does) reports null and nothing is posted; the stub returns the fee in proportion to the refunded total unless `meta.stub_fee_refund` is `none`.
  - Only the stub reports a fee so far. The real drivers do not yet read it from the gateway's answer (each gateway's field must be confirmed in its sandbox, as for refunds), so a project on a real driver books no fee until its driver reports one. The gateway's own VAT on the fee is not modelled; settlement reconciliation (later) compares these figures to the gateway's settlement file.
  - **Tap reports no fee** (checked 2026-12-13 in Tap's API reference). The charge object (`developers.tap.company/reference/charges`), the list of charges (`reference/list-all-charges`), the webhook (`reference/webhook-api`) and the payout report (`docs/payout-report`) have no fee field. Only the Download Charges CSV (`POST /v2/charges/download`, `reference/download-charges`) lists `fee`, `fee_vat` and `net_amount`, without defining them. Tap's marketplace guide (`docs/marketplace-overview`) says "Tap's payment processing fees and the applicable VAT are deducted from the total transaction amount" and its example takes them from the marketplace's share. So with Tap, `gateway_fee` stays null and nothing is posted to `gateway_fees`: **the commission and the receivable for Tap are before gateway fees**, and the money Tap pays the platform is less than the receivable by Tap's fee and its VAT. The kit does not estimate the fee: an estimate would be a wrong figure in the books. Importing the CSV (fee and the VAT on it as input VAT) waits for real Tap keys and the accountant.
- **Currency** is the payment's own (`SAR` in practice: `config('project.currency')`); the ledger keeps one account per currency.
- **Not an upgrade.** Payments made before 0.6.0 were never posted; a refund of one would leave the receivable negative. New module versions serve new projects.

## Using it from other code

```php
use App\Support\Money;
use Modules\Payments\Services\PaymentService;

$payment = app(PaymentService::class)->create(
    Money::fromMajor('120.00', 'SAR'),
    'order:'.$order->id,          // reference: same reference again returns the same payment, one gateway call
    $user,
    $order,                       // payable (morph), optional
    ['description' => 'Order #'.$order->number],
);
return $payment->redirect_url;
```

Events `PaymentAuthorized`, `PaymentPaid` and `PaymentFailed` carry the `Payment` and are a **stable contract** other modules listen to (bookings does). Each fires once, on the first move into that status, after the outermost commit, never on rollback, on a replayed webhook, or when the gateway amount differs from ours. `PaymentAuthorized` means the money is held, not taken (`payments.capture=manual`); `PaymentPaid` then fires on capture. There is no `PaymentVoided`: a voided payment was authorized first. `PaymentCreateInDoubt` (payment) fires when the gateway did not answer a create, and `ChargeNeedsReview` (payment, gateway reference, reason `extra_charge` or `mismatch`) when a charge was found that cannot be attached; listen to them to alert a person.

### Wallet top-up (the two modules stay independent)

```php
// app/Listeners/CreditWalletOnPayment.php, registered in your EventServiceProvider
public function handle(\Modules\Payments\Events\PaymentPaid $event): void
{
    $p = $event->payment;
    if (($p->meta['purpose'] ?? null) === 'wallet_topup') {   // set via create(... ['meta' => ['purpose' => 'wallet_topup']])
        app(\Modules\Wallet\Services\WalletService::class)->credit($p->user, $p->amount, 'payment:'.$p->id, 'Top-up');
    }
}
```
The wallet reference `payment:<id>` makes the credit idempotent even if the listener runs twice.

### Refunds

Refunds are always available (no install option); the driver must support them (`moyasar` and `stub` today; the others throw `NotSupported`, 501).

```php
$refund = app(PaymentService::class)->refund(
    $payment,
    'refund:'.$return->id,              // reference: same reference again returns the same refund, one gateway call
    Money::fromMajor('40.00', 'SAR'),   // null = all that is left
    'Item returned',                    // reason, optional
);
// $refund->status: succeeded | failed | pending (in doubt, see below)
```

- One refund per payment at a time, never more than what is left (`amount - refunded_amount`); a paid payment only. Refused with `RefundNotAllowed` (422, or 409 while another refund is in flight).
- The refund is reserved under the payment row lock, the gateway is called **outside** the transaction, then the answer is written. A clear refusal (4xx) marks it `failed` and the `GatewayError` rises; ask again with a new reference.
- **In doubt.** No answer or a 5xx leaves it `pending`, fires `RefundInDoubt` and returns it. Never retry it under a new reference: `payments:resolve-refund [refund] [--minutes=10]` asks the gateway and marks it `succeeded` or `failed` (exit 1 while any stays pending). A driver that can look a refund up by its gateway id (Tap) is asked about that refund; otherwise the gateway's refunded total for the payment decides. Schedule it next to `payments:reconcile`.
- **Settle by hand.** A pending refund nothing can look up (no answer, so no gateway refund id, and the gateway reports no total) stays pending and blocks further refunds of that payment. Check it in the gateway dashboard, then run `payments:resolve-refund <refund id> --succeeded` or `--failed`. It is settled the same way as a gateway answer, so the payment's and the sellers' refunded totals stay right.
- `PaymentRefunded` (payment, refund) fires once per succeeded refund after commit. Payment status becomes `partially_refunded` or `refunded` from `refunded_amount`.
- **Refunds made outside the app** (gateway dashboard): when a webhook or fetch reports more refunded than we recorded (succeeded plus pending), the difference is recorded as one refund with `source = gateway`, and `PaymentRefunded` fires for it.
- Moyasar: the refund goes to the payment on the invoice (`POST /payments/{id}/refund`, minor units, partial allowed). Moyasar takes no idempotency key for refunds, so an in-doubt refund is settled from the payment's `refunded` total. Reading the payment id and `refunded` from the invoice's `payments` list is written from the docs and **not yet checked against the sandbox**.

## How a payment is settled

1. `create()` inserts a pending row (unique `reference`), calls the driver, stores the gateway reference and redirect. If the gateway clearly refused (a 4xx answer, a driver that is not configured or cannot do it) the row is deleted, so the same reference can be retried. If the gateway did not answer (timeout, network error, 5xx), the charge may exist: the row is **kept** (see below).
2. A webhook arrives: the driver verifies the signature of the **raw body** (bad signature: 400, nothing written). The event is **claimed** in `payment_events` (unique `(driver, event_id)`, status `received → processing → processed|failed`) with one atomic update; only the delivery that wins the claim goes on. A `processed` event answers `duplicate`; one another worker is processing answers **409** (`in_flight`) so the gateway retries; a `processing` row older than `payments.webhook_stale_seconds` (300) is reclaimed. The service then **asks the gateway for the real status** (`fetchStatus`) and never uses the status in the body; only the stub, which has no gateway, trusts its own signed body.
3. The payment row is locked and moved through `apply()`, and the event is marked `processed`, in one transaction. If the gateway still says pending, or the call fails, the event is marked `failed` with the reason, so the next delivery of the same event runs again (a gateway error answers 5xx, so the gateway retries).
4. `apply()` allows only `pending -> authorized|paid|failed`, `authorized -> paid|voided|failed`; anything else is ignored. `authorized` (money held, not taken) is never treated as paid. A paid or authorized result whose amount or currency differs from ours is refused, logged and flagged in `meta.amount_mismatch`. `partially_refunded` and `refunded` are never set from a gateway status alone: they follow the recorded refunds (see Refunds).
5. `payments:reconcile [--minutes=15] [--limit=200]` re-fetches pending and authorized payments older than N minutes through the same `apply()`, and looks up in-doubt creates (below); exit 1 if any gateway call failed. It also prints how many in-doubt payments need a person (driver without a lookup).

### When the gateway does not answer a create (in doubt)

A timeout does not mean Tap did not charge. So the row stays `pending` with **`meta.create_in_doubt = true`** and no `gateway_reference` (`Payment::isInDoubt()`), and `PaymentCreateInDoubt` fires after commit. It is not a new status on purpose: other modules treat any status they do not know as finished. **`pending` can mean in doubt: never expire, cancel or delete a pending payment on a timer of your own.**

- `create()` returns the in-doubt payment (no exception), so a booking or subscription keeps its payment reference. The client endpoint answers 503 `PAYMENT_IN_DOUBT` (see Endpoints).
- **Finding the charge.** A driver that implements `Contracts\FindsCharges` (Tap and the stub) can look a charge up. Tap: `POST /v2/charges/list` filtered by our reference (`reference.transaction`) for reconcile and a same-reference retry, and `GET /v2/charges/{id}` for a webhook.
  - A **webhook** for a charge we have no `gateway_reference` for is matched by fetching that charge by its signed id from Tap and reading its `reference.transaction` there (that field is not covered by Tap's hashstring, so the body's copy is never trusted).
  - **`payments:reconcile`** and the **same reference again** (`create()` with the same reference, or the client endpoint with the same `Idempotency-Key`) list the charges with our reference. Never a second create call for the reference.
  - A charge found is attached (gateway reference, redirect URL) only if its amount and currency, and its destinations when Tap reports them, match the row; then its status is applied as usual. A mismatch or a second charge for the same reference is not attached: it is kept in `meta.charges_to_review` and `ChargeNeedsReview` fires (reason `mismatch` or `extra_charge`); a person checks the Tap dashboard and refunds it there. A paid charge is preferred over a pending one.
- **Nothing found.** The row stays in doubt until `payments.in_doubt_fail_after_minutes` (90) have passed since it was created, then it is `failed` (`PaymentFailed` fires once). 90 is above Tap's charge expiry (`transaction.expiry`, 30 minutes by default, 60 at most, `reference/charges`), so a charge that was made cannot still be paid after that.
- **No lookup** (Moyasar, HyperPay, PayTabs, Stripe): nothing settles it automatically (their webhooks carry only the gateway's id, which we never got). Reconcile leaves it and counts it as needing a person: check the gateway dashboard, then settle it by hand. It is never failed on a timer, because the charge may exist.
- A charge at Tap with no row at all (the row was never written) is not looked for. See Known limits.

Only `PaymentService` writes `status`, `paid_at` and the gateway fields (the model is fully guarded). `payment_events` is append-only (model throws on update and delete).

## Marking a stub payment paid (local development)

With `PAYMENTS_DRIVER=stub` there is no gateway page to pay on: `POST /client/payments` answers a `redirect_url` (`<return url>?stub=<id>`) that goes nowhere. To see the rest of the flow (events, ledger postings, whatever your module does when a payment is paid), mark the payment yourself:

```
php artisan payments:stub-pay 12                  # by payment id
php artisan payments:stub-pay order-1234          # or by the reference your code gave
php artisan payments:stub-pay 12 --status=failed  # paid (default) | authorized (manual capture) | failed
```

It sends the app the signed webhook the stub gateway would send, through the real webhook path (`PaymentService::handleWebhook`), so the status moves, `PaymentPaid` fires and the ledger posts exactly as they do for a real payment. Run it again and nothing changes (a status only moves forward). It only touches payments made with the `stub` driver.

**It exists only in the `local` and `testing` environments** (`APP_ENV`). In any other environment (`production`, `staging`, or any other name) the command is not registered at all (`php artisan list` does not show it) and, if it is called some other way, it refuses and changes nothing. There is no route for it. `StubPayCommandTest` proves both.

## Going live

1. Create a sandbox account, set the env keys, point the gateway webhook at your URL.
2. Make one real sandbox payment and one failed one; check both reach `paid` and `failed`, and that replaying the webhook changes nothing.
3. Only then list the pair in `PAYMENTS_TESTED` for production, per feature: `PAYMENTS_TESTED=moyasar:pay`, and `moyasar:refund` once a sandbox refund went through too. Until then production refuses that driver (503) or that feature. The older `<DRIVER>_TESTED=true` still counts for `pay`. `php artisan check:production` lists what is missing.

### Runbook: Moyasar sandbox proof

> **First real project on a gateway: run this before going live.** The kit was never run against any gateway's sandbox (no test keys at kit level; parked for the first real project). The first project that picks a gateway runs this runbook with its own test keys, adapted for that gateway, and keeps `PAYMENTS_TESTED` without that driver's pairs until it passed. Production refuses the driver until then.

Every driver here was verified with `Http::fake` only. Before the first real Moyasar project goes live, run this once against the Moyasar **test** account and note the result in the project's docs. Needs: the test secret key (`sk_test_...`), the test publishable key (`pk_test_...`) for manual capture, and a public HTTPS URL for webhooks (a tunnel such as `cloudflared` or `ngrok` to your local app is fine).

1. **Keys.** In `.env`: `PAYMENTS_DRIVER=moyasar`, `MOYASAR_SECRET_KEY=sk_test_...`, `MOYASAR_PUBLISHABLE_KEY=pk_test_...`, `APP_URL=<your public URL>`. Never use live keys for this.
2. **Webhook.** Moyasar dashboard (test mode) → Settings → Webhooks → add `<APP_URL>/api/v1/webhooks/payments/moyasar`, pick the payment events (paid, failed, authorized, captured, voided, refunded), set a secret token and put the same value in `MOYASAR_WEBHOOK_SECRET`. Moyasar asks for a 6-digit verification code when you save it. Moyasar retries a delivery 5 times on a non-2xx answer.
3. **Paid (auto capture).** `POST /api/v1/client/payments` with an `Idempotency-Key`, open the returned `redirect_url`, pay with the test Visa `4111 1111 1111 1111` (any future expiry, any CVC; complete the 3-D Secure page). Expect: the webhook answers `processed`, the payment becomes `paid`, one `payment_events` row with `status = processed` and **no `secret_token` in its payload**. Check also that `meta.moyasar_payment_id` is set (this confirms the invoice `payments` list, which the code reads but which was not checked yet).
4. **mada.** Repeat with the test mada card `4201 3201 1111 1010`.
5. **Failed.** Repeat with the failing test card `4201 3200 0001 3020`. Expect `failed`.
6. **Replay.** Resend the paid webhook from the dashboard. Expect `duplicate`, nothing changes.
7. **Reconcile.** Create a payment, do not pay it, run `php artisan payments:reconcile --minutes=0`. Expect it to stay `pending` (or `failed` once the invoice expires).
8. **Refund.** In tinker: `app(\Modules\Payments\Services\PaymentService::class)->refund($payment, 'sandbox-rf-1', \App\Support\Money::ofMinor(100, 'SAR'))`. Expect `succeeded`, payment `partially_refunded`, `refunded_amount = 100`. Then refund the rest from the Moyasar dashboard and check the webhook records it as a refund with `source = gateway`.
9. **Manual capture** (only if the project uses it). `PAYMENTS_CAPTURE=manual`. Create a payment; render the Moyasar form with the returned `client` block; pay. Expect `authorized` (not `paid`) and check that the Moyasar payment id equals our `given_id` (not yet checked). Capture with `PaymentService::capture($payment)`: expect `paid`. Repeat and void: expect `voided`.
10. **Gate.** Only after the steps you need passed, set `PAYMENTS_TESTED=moyasar:pay,moyasar:refund` (and `moyasar:capture` after step 9).

If a step behaves differently from what is written here, fix the driver and its fake in the tests before going live; the fakes were written from the docs.

## Tests

`modules/Payments/tests` (`php artisan test --testsuite=Modules`): the empty `PAYMENTS_RETURN_URL` fallback (`ReturnUrlConfigTest`), `payments:stub-pay` and its absence outside local and testing (`StubPayCommandTest`), request shape and status mapping per driver, good and bad signature per driver, stub refused in production, untested driver refused in production, webhook idempotency, "webhook cannot set status", amount mismatch, forward-only transitions, events after commit and on rollback, endpoints, ownership, permission names in `permissions:sync`, reconcile, the webhook claim (pending and failed deliveries run again, stale claims are reclaimed), refunds (full, partial, refused, in doubt and resolved, refunds made at the gateway, the per-feature production gate), manual capture (authorize, capture once, void, in-doubt capture, refusal for a driver that cannot capture, the Moyasar form flow, reconcile of authorizations), split (boot refusal per driver, required and refused splits, frozen by reference, no rows left when Tap refuses, Tap charge and refund bodies in major units including KWD, pro rata and chosen refund shares, the `tap:split` production gate), currency (`PaymentCurrencyTest`: another request currency refused, `payments.currency` ignored, the service refuses a foreign `Money` and leaves no row), in-doubt creates (`PaymentInDoubtTest`: a timeout or 5xx keeps the row, a 4xx deletes it, a webhook after the timeout settles it through the fetched charge, a forged body reference is ignored, amount mismatch and a second charge are flagged, reconcile finds the Tap charge, a same-reference retry reuses it with one create call, nothing found fails only after the expiry window, the endpoint answers 503 then 201).

Ledger (`PaymentLedgerTest`, `PaymentsConformanceTest`): every key above, replayed webhook and second apply post nothing, capture once and void nothing, a failing posting rolls the status back, commission with VAT, the refund's reversal at the original rate, the unknown-split dashboard refund, refund settled by hand, and `LedgerConformance`. Partial refunds of the platform's part round on the running total, so the reversals add back to exactly the commission and VAT of the original posting (100 at 15% refunded as 50+50 or 33+33+34 leaves both at 0). Nothing here reads a ledger balance and decides outside `post()`, so the posting itself has no race test; the first-use creation of a destination and of a ledger account does (`PaymentDestinationRaceTest`, below).

**Race tests** (`PaymentRaceTest`, `PaymentDestinationRaceTest`) need MySQL and are skipped on SQLite. `PaymentDestinationRaceTest`: six payments to one never-seen destination at once all post and make one destination row (it fails without the locking read after the unique violation). The status-changing transactions are retried up to three times, because two first postings can deadlock while creating the same account. `PaymentRaceTest` starts real PHP processes: eight deliveries of one event at once (one is processed, `PaymentPaid` fires once), a worker that holds the payment row lock while this process applies (proves `lockForUpdate`: the test fails without it), webhooks racing `payments:reconcile`, and six full refunds at once (one succeeds; the test fails without the row lock). Run them against an empty test database, never a real one (the tests truncate tables):

```
php artisan test -c phpunit.mysql.xml --filter=PaymentRace
php artisan test -c phpunit.mysql.xml --filter=PaymentDestinationRace
```

## Known limits

- In-doubt creates (0.10.0): the Tap lookups (`/charges/list` by `reference.transaction`, `GET /charges/{id}`, the `destinations` echo) are written from Tap's docs and tested with `Http::fake` only; check them in the Tap sandbox before going live. The expiry jobs of other modules (bookings, subscriptions) do not skip in-doubt payments yet. A second charge found for one reference is flagged, not refunded automatically.
- Tap reports no gateway fee (see Gateway fees): Tap commission and receivable figures are before gateway fees.
- Without a refund lookup (every driver but Tap), an in-doubt refund is settled from the payment's refunded total at the gateway. A refund made in the gateway dashboard at the same moment can make it look succeeded.
- The same refund reference again returns the first refund even if a different refund split is passed.

## Not in v1

Refunds on drivers other than Moyasar and Tap, capture on drivers other than Moyasar, split on drivers other than Tap, partial capture, settlement posting (gateway fees, settlement files) and seller onboarding, admin refund and capture endpoints, Apple Pay or saved cards and tokens, Tabby and Tamara, recurring billing, partial payments, multi-item carts, ZATCA invoices (a separate module wired through `PaymentPaid`), webhook retries from our side.

Webhook payloads are stored in `payment_events.payload` **stripped** of webhook secrets (Moyasar `secret_token`, signatures) and personal data (`config('payments.scrub')`: blocks such as `customer`, `card`, `source`, and any key ending in `email`, `phone`, `mobile`, `iban` ...). Gateway error details are masked the same way. Before enabling a new driver, add its secret field or personal blocks to that list if they are named differently. `payments:scrub-webhook-secrets` re-strips stored rows (0.1.3 runs it once in a migration); after upgrading from 0.1.2, rotate the Moyasar webhook secret.
