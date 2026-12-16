# Changelog

## 0.3.0

- **Code seam**: subscribe and pay take `coupon_code`, for the period being paid. `Contracts\PeriodCode` decides what it takes off the price before VAT; the default `NoPeriodCode` refuses it (422 `SUBSCRIPTION_CODE_NOT_ACCEPTED`), so without a module that takes codes nothing changes except that a code is never ignored. A code is never used by an automatic charge or with a free trial (422 `SUBSCRIPTION_CODE_ON_TRIAL`), and cannot be added while a payment of the period is open (409 `SUBSCRIPTION_PAYMENT_OPEN`); a new attempt after a failed payment starts at the full price. The period row holds the discounted net, VAT and total, so the sale is posted on what was charged. Used by the `coupons` module.
- New test `PeriodCodeSeamTest`.

## 0.2.0

Messages in Arabic and English (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7).

- Every message of the module has its Arabic line in `lang/ar.json` (loaded by `ModuleServiceProvider`); the language follows `Accept-Language`.
- The refusals "A subscription that is :from cannot become :to." and "The plan of a subscription that is :status cannot be changed." now name the status in words (`SubscriptionStatus::label()`, for example "past due" instead of `past_due`); the error context still carries the stored values.
- Validation errors name the fields in the request language (`Support\FieldNames`, passed to every `validate()` of the controllers).
- Inbox notices are written in the language of the request or command that sends them (unchanged behaviour: the text is stored when sent).
- Test: `SubscriptionsArabicTest`.

## 0.1.3

- Late payment (payments 0.10.0 keeps a payment whose create got no answer "in doubt" instead of removing it). At subscribe the subscription now stays pending with that payment; it is no longer rolled back (only a create that throws, which payments removes, rolls it back). The client `store` and `pay` responses add `payment.in_doubt`; when true the message is "We are confirming your payment with the bank. Check this subscription again in a minute; do not pay again." Paying again while the payment is in doubt returns the same payment and never calls the gateway's create a second time. A first payment that succeeds after the subscription expired is refunded, once (unchanged; bookings restore instead). Lead decision 2026-12-13. Tests in `SubscriptionLatePaymentTest`; the rollback test is renamed to what it covers (a create that throws).

## 0.1.2

- Fix: when the first payment cannot even be created at subscribe (gateway error, a payments refusal, a card-consent refusal) the pending subscription and its period are deleted, with no event and no notice, and the error is rethrown. Before, the row stayed (expired, with a false "Your subscription has ended" notice) and a failed attempt left residue. Payments removes its own payment row on such a failure, so nothing can land on that reference later. A payment that was created and then fails keeps the old path (expired + `SubscriptionExpired`). Tests in `SubscriptionFlowTest`.

## 0.1.1

- Fix (found in the end-to-end walk on a project with `payments.split=on`): a period was created with no split, so payments refused it (422 `PAYMENT_SPLIT_INVALID`) and nobody could subscribe or be charged. Both the checkout payment and the saved-card charge now pass an empty split (the whole payment is the platform's). Test added.

## 0.1.0

First release.

- Tables `subscription_plans`, `subscriptions`, `subscription_periods`; migration `2026_12_16_000200`; morph alias `subscription`.
- Plans: Arabic and English name, price before VAT in minor units, `monthly`, `yearly` or N `days`, trial days, `active` or `archived`, sort order, optional `commission_percent`, a feature list read with `Subscriptions::allows()` and `limit()`. Admin API and a public list of active plans.
- A subscriber is a user, a provider (its owner pays) or both (option `subscribers`). One live subscription per subscriber.
- One status machine: `pending` (first payment awaited), `trialing`, `active`, `past_due` (grace), `cancelled` (runs to the period end), `expired`. An illegal move is 409. A plan change applies at the next renewal, no proration. The plan is copied onto the subscription, so editing a plan never changes what a subscriber pays.
- Every period is a platform sale with VAT per line, no split, posted through payments (`meta.sale`). Payment reference `subscription:{id}:period:{n}:{attempt}`; the period is unique, so a period is billed once.
- Manual renewal (default): a new payment each period and a reminder (`reminder-days`). Automatic renewal (`renewal=auto`, legal): the saved card is charged by `subscriptions:renew` (hourly); a declined charge goes to `past_due` and is retried on `retry-days` until the grace days end, then the subscription expires.
- Events after commit: started, renewed, past due, cancelled, expired. Notices go through notifications when it is installed.
- Link `links/bookings`: with bookings installed, the commission of an online booking is the provider's plan percent, else `bookings.commission-percent`.
- Tests: sqlite for the flows; MySQL for the renewal race (six parallel runs charge once, one sale posted, a decline counted once).
