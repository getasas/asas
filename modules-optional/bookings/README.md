# Bookings module

A **booking** is a customer's appointment with a provider for one or more of the provider's services, at a time the provider has free. It covers a salon (services of 30 to 90 minutes, working hours, breaks), a consultation (one service, a slot), or any business that sells time. Depends on **providers** only. Payments, notifications and categories are optional.

## Install

```powershell
asas add bookings --project <path>
asas add bookings --project <path> --option bookings.payment=online --option bookings.accept=auto
```

Then `php artisan migrate` and `php artisan permissions:sync` (the admin permissions `admin.bookings.index|show|cancel`). The module schedules two commands on its own: `bookings:sync-payments` every minute (only when payments is installed) and `bookings:remind` every ten minutes. The app needs the Laravel scheduler running (`schedule:run` every minute).

## Options

All can be changed later (`reversible`); none has legal weight.

| Option | Values | Env | Meaning |
|---|---|---|---|
| `payment` | `at-venue` (default), `none`, `online` | `BOOKINGS_PAYMENT` | `none` and `at-venue` take no money in the app (the label tells the customer which). `online` needs the **payments** module: the booking holds the slot while the customer pays. The app **refuses to boot** with `online` and no payments. A booking keeps the mode it was made with. |
| `accept` | `manual` (default), `auto` | `BOOKINGS_ACCEPT` | `manual`: the provider accepts or rejects each request. `auto`: every booking is accepted at once. |
| `slot-step` | `30` (default), `15`, `60` | `BOOKINGS_SLOT_STEP` | Minutes between slot starts: with 30 a day opening at 09:00 offers 09:00, 09:30, 10:00. |
| `cancel-free-hours` | `24` (default), `0`, `2`, `12`, `48` | `BOOKINGS_CANCEL_FREE_HOURS` | Up to how many hours before the start the **customer** may cancel an **accepted** booking (403 `BOOKING_CANCEL_WINDOW_CLOSED` after). Before acceptance it is always free. The provider and the admin may cancel at any time, with a reason. |
| `reminder-hours` | `24` (default), `0`, `2`, `12` | `BOOKINGS_REMINDER_HOURS` | How long before the start the customer is reminded; `0` is off. Needs notifications. |
| `start-early-minutes` | `30` (default), `0`, `15`, `60` | `BOOKINGS_START_EARLY_MINUTES` | How many minutes before the start time the provider may press **Start** (a customer who arrives early); earlier is 422 `BOOKING_TOO_EARLY`. Complete is never allowed before the start time. |
| `commission-percent` | `0` (default), `1`, `2`, `3`, `5`, `10`, `15`, `20` | `BOOKINGS_COMMISSION_PERCENT` | The platform's commission in percent of the price **before VAT** on an online booking; the VAT on it comes out of the provider's share. It is recorded and paid out only with `payments.split=on` (a legal option); with split off the platform takes the whole payment and records no earning and no commission. Another rate: set the env by hand or rebind `BookingCommission`. |
| `late-payment` | `restore` (default), `refund` | `BOOKINGS_LATE_PAYMENT` | Online only. A payment that succeeds **after** its booking was cancelled for want of payment (`payment_expired`, for example a gateway that answered late): `restore` brings the booking back when its slot is still free and refunds it otherwise; `refund` always refunds. See "Late payment". |

Other settings are in `config/bookings.php`: `timezone` (`Asia/Riyadh`, the wall clock of working hours; times are stored in UTC), `buffer_minutes` (0, free time kept after each booking; it may run past closing), `lead_hours` (1, the soonest bookable), `max_days_ahead` (60), `hold_minutes` (15, online only), `default_capacity` (1), `max_services` (10 per booking).

## Slots

A provider's day is **weekly hours** (one or more intervals per weekday, so a break is two intervals) minus **days off**. A start is offered every `slot-step` minutes from each interval's opening, and the whole service (the sum of the booked services) must fit before closing. A slot is free while fewer than **capacity** live bookings overlap it (capacity is per provider, default 1: one chair; set it to 2 for two). Back-to-back bookings do not clash. `starts_at`, `ends_at` and `blocks_until` (end plus buffer) are stored in UTC.

A booking is taken under a lock on the **provider row**: lock, re-count what overlaps, insert. Two customers booking the last slot at once: exactly one gets it, the other gets **409 `BOOKING_SLOT_UNAVAILABLE`** (proved by the MySQL race test, see Tests). A booking that is `awaiting_payment` holds its slot for `hold_minutes`.

The schedule API takes weekday intervals in the same day (closing after opening). The slot calculator also handles an interval past midnight, but the API cannot enter one yet (limit below).

## Statuses

| Status | Meaning | Moves to | Who |
|---|---|---|---|
| `awaiting_payment` | online only: slot held, customer paying | `requested`, `cancelled` | payment (system) |
| `requested` | waits for the provider | `accepted`, `rejected`, `cancelled` | provider (accept needs `work.new`), customer, admin |
| `accepted` | confirmed | `started`, `cancelled`, `no_show` | provider, customer (inside the window), admin |
| `started` | the service is being given | `completed` | provider |
| `completed`, `rejected`, `cancelled`, `no_show` | final | none | |

Any other move is **409 `BOOKING_ILLEGAL_TRANSITION`**. `no-show` and `complete` only after the start time, and `start` from `start-early-minutes` before it (422 `BOOKING_TOO_EARLY`). `cancelled_by` is `customer`, `provider`, `admin` or `system`, with a `reason` (required for a provider reject, a provider or admin cancel; the system uses `payment_failed` or `payment_expired`).

Prices are **before VAT**; VAT (`project.vat_rate`) is computed **per service line** and the total is the sum of the lines. A booking keeps a copy of each service (names, duration, price, VAT) so later edits never change it. Money is `{minor, amount}` in the project currency (SAR).

## Online payment

With `payment=online` the booking is created `awaiting_payment` and a payment `booking:{id}` is started through the payments module; the client pays with the data the payment returns. The booking becomes `requested` when the payment is **authorized** (`payments.capture=manual`) or **paid** (`auto`). Then:

| Moment | `capture=manual` | `capture=auto` |
|---|---|---|
| accepted | the money is captured | nothing to do (already paid) |
| rejected, or cancelled before it was captured | the authorization is voided | refunded in full to the original method |
| cancelled after acceptance | refunded in full | refunded in full |
| completed, no-show | the money stays | the money stays |

Rules of the integration:

- No gateway call runs inside a database transaction. If a void or refund fails, the booking still moves and carries `release_pending`; `bookings:sync-payments` retries every minute until it works.
- **The payment events move the booking** (bookings 0.1.1): a listener on `PaymentAuthorized`, `PaymentPaid` and `PaymentFailed` (registered only when payments is installed) moves a held booking as soon as the webhook lands: authorized or paid becomes `requested` (and `accepted` with `accept=auto`, which captures), failed cancels. It acts only on `booking:{id}` payments of a booking still `awaiting_payment`, reads the payment's status from our own table (no gateway call), and leaves every move to `BookingFlow` (row lock, one move), so a repeated or out-of-order event changes nothing.
- **The listener is queued** (tries 5, backoff 10, 30, 120 s): the webhook answers at once and a capture never runs inside it. **Production needs a queue worker.** With `QUEUE_CONNECTION=sync` it runs inline inside the webhook, so an error there is logged and not rethrown. A failed capture with `accept=auto` leaves the booking `requested` with an authorized payment: the provider accepts it by hand (the log line `Booking payment event could not be applied.` is the alarm).
- **Two safety nets stay under the events**, for a lost webhook or a stopped worker: the minute command `bookings:sync-payments` (asks the gateway, expires unpaid holds, retries unfinished voids and refunds) and the client's `GET /client/bookings/{id}`, which still settles an `awaiting_payment` booking from the gateway (kept on purpose: the customer is looking at that screen as they return from the gateway page).
- A payment that fails or is voided cancels the booking (`payment_failed`) and frees the slot. Past `hold_minutes` an unpaid booking is cancelled (`payment_expired`). The payment is read **before** expiring, so a payment that landed as the hold ran out still wins; one that lands after the cancel follows the `late-payment` option (below).
- **A gateway that does not answer** the create call (payments 0.10.0) does not fail the booking: it stays `awaiting_payment` with its payment **in doubt**, and the client gets `payment.in_doubt: true` and the message "We are confirming your payment with the bank. Check this booking again in a minute; do not pay again." (on create and on show). A clear refusal from the gateway still cancels the hold (502). One payment per booking: the reference `booking:{id}` is reused, so a retry cannot charge twice.

## Late payment (0.3.0)

A booking cancelled with `payment_expired` whose payment then turns out authorized or paid (the payment webhook event or the `bookings:sync-payments` retry, whichever comes first) is decided **once**, under a lock on the provider row and then the booking row, before any gateway call; the decision is stored in `late_payment` (`restored` or `refunded`, null while there is none):

- **`restored`** (option `restore`, the default) when the slot can still be booked: the provider is active, the start is in the future, the slot is free for the same duration (other holds count; working hours and days off apply, `lead_hours` and `max_days_ahead` do not, since the customer chose the slot in time), and the customer has not booked the same provider again since the cancel. The booking goes back to `requested` (`restored_at` set; `accepted` and captured with `accept=auto`), `BookingRestored` fires, the customer and the provider are told. The offers module takes the offer use back (it may go one over a limit).
- **`refunded`** otherwise, or always with option `refund`: the booking stays cancelled, `BookingLatePaymentRefunded` fires, the customer is told, and the payment is voided or refunded in full through the usual retry (`release_pending`).

A repeated webhook or a poll that runs at the same time finds the decision taken and changes nothing. A customer cancellation or a provider rejection is never restored. Nothing is posted to the ledger here: payments posts the payment, capture and refund as usual, so a restore never posts twice. Not built (parked): holding the slot while a payment is in doubt, a free-cancel window after a restore, a fresh offer price check.
- **Split payouts** (`PAYMENTS_SPLIT=on`, Tap): the provider's gateway destination gets total minus the platform part. A booking without a destination is refused (422 `BOOKING_PROVIDER_NO_PAYMENT_DESTINATION`). The commission is the `BookingCommission` contract (`Modules\Bookings\Contracts\BookingCommission`), a rate **before VAT**; the platform's part is the commission plus the VAT on it (project VAT rate), so the provider gets the price minus both (100.00 net at 10%, VAT 15%: the customer pays 115.00, commission 10.00, VAT 1.50, the provider gets 103.50). The default reads `bookings.commission_percent` (0). Replace the binding for tiered or per-provider rates.
- The module never posts to the ledger: payments posts every payment, capture, refund and split. For that reason there is no ledger conformance test here; the postings are covered by the payments tests.

## Pricing seam (0.2.0)

A module can lower a service price when a booking is made by binding `Modules\Bookings\Contracts\ServicePricing` (the `offers` module does). `quote()` is read only and returns a `ServiceDiscount` (integer minor units before VAT, plus a reference such as `offer:12`) per service; `redeem()` runs inside the booking transaction, after the provider row is locked, and may refuse with `BookingException::priceChanged()` (409 `BOOKING_PRICE_CHANGED`: the customer asks again and is priced again). The default binding `NoPricing` does nothing. VAT is then computed **per line on the discounted price**, the commission on the sum of the discounted nets (a subscription plan's rate too). Each booking item keeps `list_price_minor`, `discount_minor` and `pricing_ref`, so history never depends on a live offer (the API shows `price` = what is charged before VAT, `list_price`, `discount`, `pricing_ref`). A reschedule never prices again; there is none yet.

## Discount code seam (0.5.0)

`POST client/bookings` takes an optional `coupon_code`. A module takes it by binding `Modules\Bookings\Contracts\CheckoutCode` (the `coupons` module does): `quote()` returns the discount per line, on top of the pricing seam, and `redeem()` runs inside the booking transaction. The default `NoCheckoutCode` refuses a code (422 `BOOKING_CODE_NOT_ACCEPTED`). A booking item's `discount` then holds the offer and the code together. With split payouts a code the platform pays for does not lower the provider's share and can be at most the platform's part (without split payouts no provider share is recorded at all); and an online booking never becomes free (422 `BOOKING_CODE_NOT_USABLE`).

## Endpoints
Under `/api/v1`. Errors are `data.error_code` plus the HTTP status.

Client (logged in):

- Finding `provider_id`: `GET client/provider-directory` (public, with `q` and paging) lists the active providers and `GET client/provider-directory/{id}` shows one; both come from the providers module. `GET client/providers` is not that list, it is the user's own memberships.
- `GET client/bookings/services?provider_id=`: active services, price `{minor, amount}`.
- `GET client/bookings/slots?provider_id=&date=YYYY-MM-DD&service_ids[]=`: free starts (ISO, bookings timezone) for the total duration.
- `POST client/bookings` `{provider_id, service_ids[], starts_at, notes?, coupon_code?}`: 201. 409 slot gone, 422 bad services or provider.
- `GET client/bookings?scope=upcoming|past&status=&per_page=`, `GET client/bookings/{id}`, `POST client/bookings/{id}/cancel` `{reason?}`.

Provider (`/provider/{provider}/...`, `provider.can:`; staff allowed where marked):

- `GET|POST booking-services`, `PUT|DELETE booking-services/{id}`: ability `bookings.manage` (owner and manager). Price is a major-unit string, for example `"250.50"`; `DELETE` hides the service, past bookings keep their copy.
- `GET|PUT booking-schedule`: `bookings.manage`. The PUT **replaces** `hours[]` `{weekday 0=Sunday..6, opens, closes}`, `days_off[]` `{date, reason?}` and `capacity`; overlapping or inverted intervals are 422.
- `GET bookings` (filters `status`, `date`, `scope`), `GET bookings/{id}`, `POST .../reject|cancel|start|complete|no-show`: `work.bookings` (staff allowed). `POST .../accept`: `work.new` (so provider `block-on-debt` applies).

Admin (`rbac.auto`): `admin.bookings.index` (filters `status`, `provider_id`, `customer_id`, `from`, `to`), `admin.bookings.show`, `admin.bookings.cancel` (`reason` required).

The module adds `bookings.manage` to the providers `manager` role at boot; owners already have everything and staff have `work.*`. Postman: the project's own collection (`php artisan postman:generate`, written in `.docs/`) lists every route with a body that works as sent. A small hand-made collection with SAR examples is in the module folder, `backend/modules/Bookings/postman/bookings.postman_collection.json`.

## Events (a contract for other modules)

All are in `Modules\Bookings\Events`, `final`, dispatched **after commit**, and carry `public readonly Booking $booking` (with `provider_id`, `customer_id`, `total_minor`, `cancelled_by`, `reason`). Listen to them for reviews, loyalty, statistics or a calendar; the module itself does not do those.

| Event | When |
|---|---|
| `BookingRequested` | the booking **becomes requested**: at creation for `none` and `at-venue`, after payment for `online` (not while `awaiting_payment`) |
| `BookingAccepted` | accepted by the provider, or at once with `accept=auto` |
| `BookingRejected` | rejected by the provider |
| `BookingCancelled` | cancelled by anyone, including the system (check `cancelled_by`) |
| `BookingStarted`, `BookingCompleted`, `BookingNoShow` | the provider's day-to-day moves |
| `BookingRestored` | a booking cancelled for want of payment came back because its payment arrived late and the slot was free (0.3.0) |
| `BookingLatePaymentRefunded` | a late payment could not restore its booking and will be refunded (0.3.0) |

With notifications installed, the module itself sends: the provider's members are told of a request, of a customer cancellation and of a restored booking; the customer is told of acceptance, rejection, any other cancellation, a restored booking and a late payment that will be refunded, and reminded `reminder-hours` before the start (`bookings:remind`, once per booking).

The booking morph alias is `booking` (a payment's `payable` points to it).

## Account deletion

The eraser `bookings` **refuses** the deletion (409 `BOOKING_ACCOUNT_HAS_BOOKINGS`) while the customer has a live booking that has not ended more than a day ago, because cancelling and refunding means gateway calls that must not run inside the deletion transaction. The customer cancels (or the admin cancels a stuck one) and deletes again. After that the booking notes are cleared; the rows stay for the provider's records and the ledger.

## Limits (not in 0.1.0)

Coupons typed by the customer, provider subscriptions, commission tiers (the `BookingCommission` seam exists), payouts (payments and ledger do those), branches, at-home or online meeting location, calendar sync, chat, statistics. Also: no reschedule (cancel and book again), no recurring bookings, no walk-in source, one cancel policy for the whole project (not per provider), a no-show keeps the money (no automatic penalty or partial refund), no partial refunds, and the schedule API cannot enter an interval that closes after midnight.

## Tests

`modules-optional/bookings/tests` run inside a project with the module installed:

```powershell
php artisan test --filter=SlotCalculatorTest    # pure slot maths
php artisan test --filter=BookingFlowTest       # at-venue flow, statuses, permissions, eraser
php artisan test --filter=BookingPaymentsTest   # online with the stub gateway (needs payments)
php artisan test --filter=LatePaymentTest       # late payment: restore, refund, option, gateway timeout
php artisan test -c phpunit.mysql.xml --filter=BookingRace   # MySQL only
```

`BookingRaceTest` also races a late-payment restore against new bookings for the same slot: exactly one of them gets it.

`BookingRaceTest` runs real parallel processes (eight clients on the last slot, overlapping starts, capacity 2) and needs MySQL: on sqlite it is **skipped, and a skip is not a pass**. Run it against an **empty test database** (it truncates every table in it) before trusting the module. Taking the provider-row lock out of `BookingFlow::create` makes it fail, which is how the test was checked.
