# offers 0.1.0

A provider's offers on its bookable services: a percent or a fixed amount off for a period, optionally limited in number, approved by the admin. When a customer books, **bookings** prices the booking with the best valid offer.

Depends on `bookings`, `providers` and `approvals`. It uses the pricing seam of bookings 0.2.0 (`Modules\Bookings\Contracts\ServicePricing`); nothing else in bookings knows about offers.

## Options (install options, all in `.env`)

| Option | Values (default first) | Meaning |
|---|---|---|
| `approval` | required, off | `required`: a new offer, and a change to its discount, period, limit or services, waits for an admin. `off`: a provider's offer is live at once |
| `max-discount-percent` | 70, 50, 90 | The most one service line can be reduced, in percent of its price before VAT. A free line is not allowed (it would make a zero payment and a zero commission line). Checked when an offer is saved and again when a booking is priced, so lowering it changes live offers |

A bad value stops the app at boot with the reason.

## How an offer is priced

- **Valid** means: approved (`status=active`), switched on by the provider (`is_active`), now between `starts_at` and `ends_at`, not deleted, uses left, and the service is one of its services and belongs to the offer's provider.
- **When:** at the moment the customer books. A reschedule does not price again (there is no reschedule yet).
- **Which:** per service line, the offer with the **largest money discount** wins; equal discounts go to the lowest offer id. Offers never stack. Two offers on one provider may overlap in time and services; nothing blocks it.
- **How much:** percent rounds half up on the line's price before VAT; a fixed amount is taken off **each** line it applies to. Never more than the line's price and never more than the cap (`max-discount-percent`).
- **VAT and commission:** VAT is per line on the discounted price; the commission (the bookings rate, or a subscription plan's) is on the sum of the discounted nets, then the VAT on the commission as in bookings.
- **Frozen:** the booking item keeps `list_price`, `discount` and `pricing_ref` (`offer:12`), so history never depends on a live offer.

## Uses of a limited offer

One use = one booking (an offer on two services of the same booking is still one use). Uses are rows in `offer_redemptions`, counted where `released_at` is null; there is no counter column to drift. Inside the booking transaction, after bookings locks the provider, `redeem()` locks the offers in ascending id order and checks again that each is live, has uses left and gives the same integer discount; otherwise the booking is refused with **409 `BOOKING_PRICE_CHANGED`** and nothing is saved (the customer asks again and is priced again). A **cancelled** booking (customer, provider, admin, an expired or failed payment hold) or a **rejected** one gives its use back (one release per booking, a replayed event does nothing); a **no-show** and a **completed** booking keep it. A booking that bookings restores after a late payment (`BookingRestored`, bookings 0.3.0) takes its use back, even if that puts the offer one over its limit (the customer paid that price in time).

## Approval

`pending` (waits) → `active` (approved) / `rejected` (with `reject_reason`) / `disabled` (by the admin). The provider's own switch is `is_active`.

- A new offer is `pending` with one approval request (`offers.approval=required`). The admin approves (`status` becomes `active`) or rejects with a reason.
- Editing the **name, description or `is_active`** of a live offer changes nothing about its status. Editing the **discount, period, limit or services** of a live or rejected offer sends it back to `pending` with a new request. A pending offer is edited in place (the admin sees the live values when deciding; approvals refuses a stale approve).
- An offer with no services is inert, and approving one is refused (422 `OFFER_NO_SERVICES`).
- Admin `disable` works on any offer (a pending request is closed); a disabled offer stays disabled when the provider edits it. `enable` puts it back to `active`.
- The generic approvals endpoints also work (`admin.approvals.*`): the offer takes the status when decided.

## API

Public, no login, throttled: `GET /api/v1/client/offers?provider_id=&service_id=` (one of them is required): the live offers with uses left, each with its services' price now and `price_after` (before VAT).

Provider (`offers.manage`: owner and manager; staff cannot): `GET|POST /api/v1/provider/{provider}/offers`, `GET|PUT|DELETE /{offer}`. Body: `name_ar`, `name_en?`, `description_ar?`, `description_en?`, `discount_type` (`percent` or `fixed`), `percent` (string, "12.5") or `amount` (major units, "15.50"), `starts_at`, `ends_at`, `max_uses?`, `is_active?`, `service_ids[]` (the provider's own services). Money is a string in, `{minor, amount}` out. A delete closes a waiting request.

Admin (`rbac.auto`: the route name is the permission): `admin.offers.index` (filters `status`, `provider_id`), `show`, `approve`, `reject` (`reason` required), `disable`, `enable`.

Refusals carry a code (`error_code`): `OFFER_NOT_PENDING` 409, `OFFER_NO_SERVICES` 422, `OFFER_INVALID_SERVICES` 422, `OFFER_INVALID_DISCOUNT` 422, `OFFER_INVALID_DATES` 422, `OFFER_ALREADY_DISABLED` 409, `OFFER_NOT_DISABLED` 409, and from bookings `BOOKING_PRICE_CHANGED` 409.

## Limits (not in 0.1.0)

Coupons typed by the customer (a coupons module), banners (sliders), stacking offers, a limit per customer, an "all my services" flag, an offer by weekday or hour, validity by the appointment date (the date the customer books counts), buy-one-get-one and packages. The provider is not notified when an offer is approved or rejected (it sees the status; the admin inbox comes from approvals).

## Tests

`php artisan test --filter=Offer` (sqlite). `OfferRaceTest` needs MySQL and is **skipped on sqlite: a skip is not a pass**; run `php artisan test -c phpunit.mysql.xml --filter=OfferRace` against an empty test database (it truncates). `OfferCommissionTest` needs the payments module and skips without it.
