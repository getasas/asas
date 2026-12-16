# Subscriptions module (`kit/subscriptions` 0.1.1)

A **plan** is something a customer or a provider pays for every period (a month, a year, N days) in return for what the plan gives (features, limits, a lower commission). A **subscription** is one subscriber on one plan. Depends on **identity**, **ledger** and **payments**. Notifications, providers and bookings are optional.

## Install

```powershell
asas add subscriptions --project <path>
asas add subscriptions --project <path> --option subscriptions.renewal=auto --option payments.saved-cards=on
```

Then `php artisan migrate` and `php artisan permissions:sync` (admin permissions `admin.subscription-plans.*` and `admin.subscriptions.*`). The module schedules `subscriptions:renew` hourly and `subscriptions:remind` daily at 09:00; the app needs the Laravel scheduler running (`schedule:run` every minute).

## Options

All can be changed later (`reversible`). Only `renewal` has legal weight: `auto` needs `acknowledged` in the plan file.

| Option | Values | Env | Meaning |
|---|---|---|---|
| `subscribers` | `auto` (default), `users`, `providers`, `both` | `SUBSCRIPTIONS_SUBSCRIBERS` | Who subscribes. `auto` is providers when the providers module is installed, else users. A provider subscribes through its owner. |
| `renewal` | `manual` (default), `auto` | `SUBSCRIPTIONS_RENEWAL` | `manual`: each period is a new payment the subscriber makes, with a reminder. `auto`: the saved card is charged when the period ends. `auto` needs `payments.saved-cards=on`, a driver that can charge a saved card, and the customer's consent when subscribing; the app **refuses to boot** otherwise. |
| `grace-days` | `7` (default), `0`, `3`, `14` | `SUBSCRIPTIONS_GRACE_DAYS` | Days the subscriber keeps the plan after a period ended unpaid (`past_due`), before it expires. |
| `retry-days` | `1,3,5` (default), `1,3`, `2,5` | `SUBSCRIPTIONS_RETRY_DAYS` | Automatic renewal only: days after a failed charge for each retry. Retries stop when the grace days end. |
| `trial` | `once` (default), `per-plan`, `off` | `SUBSCRIPTIONS_TRIAL` | A plan's trial days are given once per subscriber, once per subscriber and plan, or never. A trial needs no card. |
| `reminder-days` | `7,1` (default), `3`, `7,3,1` | `SUBSCRIPTIONS_REMINDER_DAYS` | Days before a period ends that the subscriber is reminded, each once. Needs notifications. |

## Plans

Admin creates plans: `name_ar`, `name_en`, optional descriptions, `price_minor` (before VAT, integer halalas), `period` (`monthly`, `yearly`, `days` with `period_days`), `trial_days`, `status` (`active` or `archived`), `sort_order`, `commission_percent` (nullable) and `features` (a map: a boolean, a number or a string per key). Read them in code with `Subscriptions::current($subscriber)`, `Subscriptions::allows($subscriber, 'feature')` and `Subscriptions::limit($subscriber, 'feature')`. Archiving a plan stops new sales only; running subscriptions keep what they bought: the price and features are copied onto the subscription.

## Statuses

| Status | Meaning | Moves to |
|---|---|---|
| `pending` | made, the first payment is awaited (a paid plan; expires after `pending_minutes` unpaid) | `active`, `expired` |
| `trialing` | free trial running | `active`, `past_due`, `cancelled` |
| `active` | paid period running | `active` (renewed), `past_due`, `cancelled` |
| `past_due` | the period ended unpaid; the plan still works for the grace days | `active`, `cancelled`, `expired` |
| `cancelled` | will not renew; works to the period end | `trialing` or `active` (resume), `expired` |
| `expired` | final | none |

Any other move is **409 `SUBSCRIPTION_ILLEGAL_TRANSITION`**. `pending` is the one status beyond the five the brief lists: a paid plan has no paid period before the first payment, and the subscriber must not hold access for free meanwhile.

A **plan change** is saved on the subscription and applied at the next renewal at the new plan's price. There is no proration. Choosing the current plan again cancels a waiting change.

## Money

Each period is **a sale of the platform**: the price is before VAT, VAT (`project.vat_rate`) is computed on that line, and the payment carries `meta.sale` so payments posts receivable, sales and VAT payable. There is no split and no provider share. The payment reference is `subscription:{id}:period:{n}:{attempt}`; `(subscription, number)` is unique, so a period is billed once even if the command runs twice. The first period is a normal payment (the client opens the returned `redirect_url`).

**Late payment.** When the gateway does not answer the create, payments keeps the payment in doubt: the subscription stays pending, the response has `payment.in_doubt: true` and tells the customer not to pay again, and paying again returns the same payment (the gateway is never asked twice). A first payment that succeeds after the subscription expired (`pending_minutes`) is refunded to the original method, once; the subscription is not revived. (Bookings restore a booking instead, when its slot is still free, by their option `late-payment`.)

## Renewal

- **Manual (default):** when a period ends unpaid the subscription becomes `past_due`; `POST .../pay` makes the payment for the next period (renewing from the old end if paid inside the grace days). It expires after `grace-days`. Reminders go out before the end.
- **Automatic:** `subscriptions:renew` charges the saved card of the first payment. Declined: `past_due`, a retry on each `retry-days` step, then `expired` when the grace days end. A charge whose answer never came is **never charged again**: payments settles it, and the subscription stays as it is until then (it can stay active for up to a day).
- A trial has no card. With automatic renewal the card is saved at the first payment, so the first period after a trial is paid by hand and renews by itself from then on.

`subscriptions:renew` takes a row lock, opens the period under it and asks payments by reference, so several runs at once charge once (proved on MySQL).

## API

Client (`/api/v1/client`):

| Route | Name | Purpose |
|---|---|---|
| `GET plans` | `client.plans.index` | active plans, in order (public) |
| `GET subscriptions`, `GET subscriptions/{id}` | `client.subscriptions.index`, `show` | mine |
| `POST subscriptions` | `client.subscriptions.store` | `plan_id`, optional `subscriber` (`user` or `provider`), `provider_id`, `save_card`, `consent`, `coupon_code` |
| `POST subscriptions/{id}/pay` | `client.subscriptions.pay` | pay the next period by hand (optional `coupon_code`) |
| `POST subscriptions/{id}/cancel` | `client.subscriptions.cancel` | cancel at the period end |
| `POST subscriptions/{id}/resume` | `client.subscriptions.resume` | undo a cancel before the end |
| `POST subscriptions/{id}/change-plan` | `client.subscriptions.change-plan` | `plan_id`, applied at the next renewal |

Admin (`/api/v1/admin`, permission = route name): `subscription-plans` (index, show, store, update) and `subscriptions` (index, show, `POST {id}/cancel`).

Errors: 409 `SUBSCRIPTION_ILLEGAL_TRANSITION`, `SUBSCRIPTION_CANNOT_CHANGE_PLAN`, `SUBSCRIPTION_ALREADY_EXISTS`; 422 `SUBSCRIPTION_PLAN_UNAVAILABLE`, `SUBSCRIPTION_NEEDS_CARD`; 403 `SUBSCRIPTION_SUBSCRIBER_NOT_ALLOWED`; 502 `SUBSCRIPTION_PAYMENT_UNAVAILABLE`. With a discount code: 422 `SUBSCRIPTION_CODE_NOT_ACCEPTED`, `SUBSCRIPTION_CODE_ON_TRIAL`; 409 `SUBSCRIPTION_PAYMENT_OPEN`. A Postman collection is in `postman/`.

## Discount code seam (0.3.0)

A module takes a `coupon_code` by binding `Modules\Subscriptions\Contracts\PeriodCode` (the `coupons` module does); the default refuses it. A code lowers the net price of the one period being paid by hand, before VAT. It is never applied to an automatic charge or a free trial, and it cannot be added while a payment of that period is open.

## Events

`SubscriptionStarted`, `SubscriptionRenewed`, `SubscriptionPastDue`, `SubscriptionCancelled`, `SubscriptionExpired`, all dispatched after commit. With notifications installed the subscriber is told of each, plus the ending reminder.

## Commission per plan (with bookings)

When both modules are installed the add-module step copies `links/bookings`: the commission of an online booking is the provider's plan `commission_percent` while its subscription is entitled (`trialing`, `active`, `cancelled` until the end), else `bookings.commission-percent`. The link rebinds only `BookingCommission`. A `past_due` subscriber pays the normal rate.

## Out of scope

Proration, discounts other than the code seam, invoice PDFs and numbering, commission invoices and payouts to providers, paying a subscription from the wallet, usage-based billing, pausing a subscription.

## Verification

- sqlite: 46 tests (flows, API, automatic renewal, conformance) and 6 for the bookings link, which run in a project that has both modules.
- MySQL: the renewal race (six parallel runs, one sale in the ledger, a decline counted once). Run `php artisan test -c phpunit.mysql.xml --filter=RenewalRace` against an **empty** test database (it truncates). On sqlite it is skipped, and a skip is not a pass.
- **Not verified against a live gateway:** the Tap and Moyasar saved-card calls (payments 0.8.0) are tested only with faked HTTP. A real driver stays refused in production until its sandbox passes and `<driver>:charge_saved` is in `PAYMENTS_TESTED`.
