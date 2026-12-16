# Changelog

## 0.5.1

- Migration files re-dated into the past, same order among all modules: `2026_12_16_000700` (add_price_adjustment_to_booking_items, was `2026_12_28_000100`); `2026_12_16_001300` (add_late_payment_to_bookings, was `2027_01_08_000100`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

- `FIRST-STEPS.md`: a walk through the first booking, call by call (sign up, the code, provider, services, slots, book, pay with the stub, accept, review), run for real. A new project gets it as `.docs/modules/bookings-first-steps.md`, linked from `.docs/getting-started.md`.
- The README no longer links the hand-made Postman collection with a path that did not exist in a project, and its title no longer carries an old version.
- Docs only: the README says where a customer finds `provider_id` (the providers module's public `GET client/provider-directory`, from providers 0.4.0). No code change.

## 0.5.0

- **Code seam**: the booking request takes `coupon_code`. `Contracts\CheckoutCode` (`quote` reads, `redeem` runs inside the booking transaction) decides what it gives; the default `NoCheckoutCode` refuses it (422 `BOOKING_CODE_NOT_ACCEPTED`), so without a module that takes codes nothing changes except that a code is never ignored. A code's discount is per line before VAT on top of the pricing seam's; `discount_minor` on an item is both together. With a platform-funded code and split payments the provider's share is what it was without the code, and a discount bigger than the platform's part is refused (422 `BOOKING_CODE_NOT_USABLE`); a code cannot make a booking paid in the app free. Used by the `coupons` module.
- New test `CheckoutCodeSeamTest`.

## 0.4.0

- **Arabic messages** (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7): every message of the module has its Arabic line in `lang/ar.json` (loaded by `ModuleServiceProvider`), chosen by `Accept-Language`. Field names in validation errors come from `Support\FieldNames` (passed to every `validate()` call).
- `BookingStatus::label()` gives the status in words in the request's language; the `BOOKING_ILLEGAL_TRANSITION` sentence uses it (English now reads "awaiting payment", "awaiting acceptance", "in progress", "no-show" for those statuses). The stored and returned status values, and the `from` and `to` fields of that error, are unchanged.
- New test `BookingArabicTest`.

## 0.3.0

- **Late payment**: a payment that turns out authorized or paid after its booking was cancelled with `payment_expired` is decided once, under the provider lock and then the booking lock, before any gateway call. New install option `late-payment` (env `BOOKINGS_LATE_PAYMENT`): `restore` (default) brings the booking back to `requested` (or `accepted` and captured with `accept=auto`) when the provider is active, the start is in the future, the slot is free for the same duration and the customer has not booked the same provider again; otherwise, and always with `refund`, the booking stays cancelled and the payment is voided or refunded through the usual retry. The app refuses to boot with another value. A repeated webhook or a poll at the same time changes nothing (proved by a MySQL race test against new bookings for the slot).
- New nullable columns on `bookings` (migration `2027_01_08_000100`): `late_payment` (`restored` or `refunded`) and `restored_at`; both in the booking API.
- New events `BookingRestored` and `BookingLatePaymentRefunded` (after commit); with notifications the customer (and, on a restore, the provider) is told.
- A gateway that does not answer the create call (payments 0.10.0) keeps the booking `awaiting_payment` with its payment in doubt instead of failing; the client create and show responses carry `payment.in_doubt` and the message "We are confirming your payment with the bank. Check this booking again in a minute; do not pay again." A clear refusal still cancels the hold (502).
- `Availability::isFree()` and `starts()` (and `SlotCalculator::starts()`) take `$window` (default `true`); `false` skips `lead_hours` and `max_days_ahead` (used by the restore).

## 0.2.1

- Test only: with payments 0.9.0 a refund of a split booking payment lowers the provider's `earnings` (the gateway takes the share back from its wallet) instead of posting a `provider_owes` debt; `BookingPaymentsTest` asserts that. No code change.

## 0.2.0

- **Pricing seam:** `Contracts\ServicePricing` (`quote` reads, `redeem` runs under the provider lock and may refuse with 409 `BOOKING_PRICE_CHANGED`) and `ServiceDiscount`; the default `NoPricing` changes nothing, so a project without a pricing module behaves exactly as 0.1.4. A discount is an integer in minor units before VAT, clamped to the line price; VAT is per line on the discounted net, the commission is on the sum of the discounted nets. Used by the new `offers` module.
- New nullable columns on `booking_items` (migration `2026_12_28_000100`): `list_price_minor`, `discount_minor` (default 0), `pricing_ref`. The item's `price_minor` stays what is charged before VAT. The booking API items now also show `list_price`, `discount` and `pricing_ref`.

## 0.1.4

- **Time guards:** `start` is refused (422 `BOOKING_TOO_EARLY`) earlier than `start-early-minutes` before the start time (new install option, default 30; `0` = not before the start time); `complete` is refused before the start time. Both compare absolute times, so the booking timezone does not matter.
- Creating a service returns the stored values (`is_active`, `sort_order`), not nulls.
- The reminder text shows a readable time ("Tue 15 Dec 2026, 10:00", booking timezone, app locale) instead of an ISO string (`Present::readable()`).

## 0.1.3

- New install option `commission-percent` (env `BOOKINGS_COMMISSION_PERCENT`, default 0), recorded in `module.json` so plans and the catalog see it; the config key `bookings.commission_percent` reads it (it was a hard-coded `0`).

## 0.1.2

- **Fix (money):** the commission is a rate before VAT and the VAT on it comes out of the provider's share. The platform's part is now commission plus VAT on it (`BookingFlow`), not the bare commission treated as gross: 200.00 net at 10% posts commission 20.00 and VAT 3.00 (it was 17.39 and 2.61). `BookingCommission::platformPart()` now returns the commission before VAT (capped at the net). No upgrade path: new versions serve new projects.

## 0.1.1

- Listens to `PaymentAuthorized`, `PaymentPaid` and `PaymentFailed` (only when payments is installed): a held booking moves at once instead of waiting for the poll. The listener is queued (tries 5, backoff 10, 30, 120 s) and reads the payment from our own table, so no gateway call and no out-of-order cancel.
- `bookings:sync-payments` and the client show poll stay as safety nets (see README).

## 0.1.0

First release (council 2026-12-09-bookings-design).

- Tables `booking_services`, `booking_hours`, `booking_days_off`, `booking_provider_settings`, `bookings`, `booking_items`; migration `2026_12_13_000100`; morph alias `booking`.
- A provider's bookable services (duration, price before VAT, optional `category_id`), weekly hours with breaks, days off, per-provider capacity. Slots are computed from them (step, buffer, lead time, max days ahead); back-to-back and past-midnight intervals are handled.
- A booking of one or more services; VAT per line, total is the sum of the lines; items keep a copy of the service. Taken under a lock on the provider row, so the last slot goes to exactly one customer (409 `BOOKING_SLOT_UNAVAILABLE`).
- One status machine: awaiting_payment, requested, accepted, started, completed, rejected, cancelled, no_show; an illegal move is 409.
- Options `payment` (`at-venue` default, `none`, `online`), `accept` (`manual` default, `auto`), `slot-step`, `cancel-free-hours`, `reminder-hours`; all reversible, none legal. `online` without the payments module refuses to boot.
- Online payment through payments: slot held while paying, capture on accept (manual capture), void or refund on reject or cancel, expiry of unpaid holds, a failed void or refund retried by `bookings:sync-payments`; split payouts with a `BookingCommission` contract (default config percent, 0).
- Client, provider (`bookings.manage` for services and schedule, `work.bookings` and `work.new` for the day-to-day, staff allowed) and admin endpoints; `permissions:sync` registers `admin.bookings.*`.
- Events `BookingRequested`, `Accepted`, `Rejected`, `Cancelled`, `Started`, `Completed`, `NoShow` (after commit); notifications and the `bookings:remind` reminder when the notifications module is installed.
- Account-deletion eraser: refuses while a booking is live, clears notes after.
- Tests: slot calculator, at-venue flow, online payment with the stub gateway, MySQL race test.
- Depends on providers.
