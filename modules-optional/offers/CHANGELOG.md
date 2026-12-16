# Changelog

## 0.2.1

Migration file re-dated into the past, same order among all modules: `2026_12_16_000800` (create_offers_tables, was `2026_12_29_000100`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

## 0.2.0

Messages in Arabic and English (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7).

- Every message of the module has its Arabic line in `lang/ar.json` (loaded by `ModuleServiceProvider`); the language follows `Accept-Language`.
- The validation in the three controllers names its fields (`Support\FieldNames`), so validation errors read the field name in the request language. Field names shared with bookings use its lines.
- Test: `OffersArabicTest`.

## 0.1.1

- A booking restored after a late payment (`BookingRestored`, bookings 0.3.0) takes its offer use back (the release is undone, idempotent; it may go one over a limit).

## 0.1.0

First release.

- Tables `offers`, `offer_services`, `offer_redemptions` (migration `2026_12_29_000100`); morph alias `offer`.
- An offer: provider, services, percent (hundredths, "12.5") or a fixed amount off each line, start and end, the provider's on/off switch, optional limit of uses, name and description in Arabic and English.
- Admin approval through the approvals module (option `approval`, default `required`): a new offer, and a change to the discount, period, limit or services of a live or rejected offer, waits as `pending`; the admin approves, or rejects with a reason (the provider sees it, edits and sends again). Admin can disable and enable at once; the provider cannot undo that.
- Bookings uses the best valid offer per service line (largest money discount, ties the lowest id, no stacking) through the `ServicePricing` seam added in bookings 0.2.0. VAT is per line on the discounted price; the commission (also a subscription plan's) is on the discounted net.
- A limited offer counts uses as rows (`offer_redemptions`), under a lock on the offer row, in a fixed order (provider, then offers ascending). A cancelled or rejected booking gives its use back (idempotent); a no-show and a completed booking keep it.
- A quote can go stale: at booking time the offer is checked again under its lock (still live, uses left, same discount) and a booking that cannot keep it is refused with 409 `BOOKING_PRICE_CHANGED`; the customer asks again and is priced again.
- Options `approval` (required, off) and `max-discount-percent` (50, 70, 90; the cap applies when an offer is saved and again when a booking is priced).
- Public list of live offers (`client.offers.index`) with each service's price and price with the offer; provider CRUD (`offers.manage`: owner and manager); admin list, show, approve, reject, disable, enable.
