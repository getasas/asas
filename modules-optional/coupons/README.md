# coupons 0.1.0

Discount codes a customer types at checkout: a percent (with an optional largest amount) or a fixed amount, with a start and end, use limits and a minimum order, for everything or for one kind of order.

Depends on `identity` and `ledger`. It works with **bookings** and **subscriptions** when they are installed (`links/bookings`, `links/subscriptions`); it does not depend on them. With neither installed, codes can be managed and checked but no order takes one until the project's own code calls `CouponCheckout`.

## Options (install options, all in `.env`)

| Option | Values (default first) | Meaning |
|---|---|---|
| `funded-by` (legal) | platform, provider | Who pays for the discount. `platform`: the discount comes out of the platform's side (with split payouts the provider gets the same share as without the code; see Money below). `provider`: the price is simply lower, so the provider's share and the commission are lower too (also the right value for a single business that is its own provider). Choosing `provider` needs `acknowledged` in the plan file |
| `stacking` | off, on | Whether a code may be used on a booking that already has an offer. `on`: the code applies to the price after the offer |

A bad value stops the app at boot with the reason. A subscription is the platform's own sale, so the platform always pays there, whatever `funded-by` says.

## A coupon

- **Code:** 3 to 40 letters (Latin or Arabic), digits, `-` or `_`; unique, case-insensitive; stored upper-case; Arabic-Indic digits are read as Latin ones. A deleted coupon keeps its code.
- **Kind:** `percent` (`"12.5"`, up to two decimals, rounded half up, optional `max_discount`) or `fixed` (`"15.50"`, never more than the order).
- **Amounts are before VAT.** The discount lowers the net price; VAT is then computed on the discounted price.
- **Limits:** `starts_at`, `ends_at`, `is_active`, `max_uses` (empty = no limit), `max_uses_per_user` (1 when not sent; `null` = no limit), `min_amount` (on the price after offers), `applies_to` (`bookings`, `subscriptions` or empty for all).

## Uses

A use is **reserved** when the order is made, inside the order's transaction, under a lock on the coupon, so two orders cannot take the last use. One use per order; calling again for the same order returns the same use.

| What happens | The use |
|---|---|
| booking cancelled (customer, provider, admin, expired or failed payment hold) or rejected | given back |
| booking restored after a late payment | taken again, even over the limit (the customer paid that price in time) |
| booking completed or no-show | kept |
| subscription period payment failed, or a new attempt replaces it | given back |
| subscription expired (or cancelled with nothing paid) | unpaid periods give their use back |
| subscription payment refunded because it arrived after the end | given back |
| any other refund of a used order | kept |

## Money (platform pays)

No money moves for a coupon: the customer pays less, and payments records what was really paid. When the order's payment is in, the module posts what the platform paid (the customer's saving, VAT included) to two memo accounts, `coupon_discounts` and `coupon_discounts_contra` (rule `coupon_platform_funded`), and reverses it in proportion to refunds. It answers "what did coupons cost", it is not a balance and nothing is owed to anyone.

What the provider sees depends on split payouts (`PAYMENTS_SPLIT`):

- **On:** the provider's destination gets the same share as without the code. The platform's commission, and so the commission invoice, is lower by the discount.
- **Off:** the whole payment is the platform's own sale, at the reduced price. The kit records no provider share and no commission at all, with or without a code. If you pay providers yourself outside the kit, pay them on the price before the code: `GET admin/coupons/{coupon}/redemptions` lists each order with its discount.

Rules that follow from the platform paying:

- Codes work only on money paid in the app: a booking paid at the venue refuses them (`COUPON_NEEDS_ONLINE_PAYMENT`).
- With `PAYMENTS_SPLIT=on` the discount can be at most the platform's commission (with its VAT) of that booking, otherwise the code is refused (`BOOKING_CODE_NOT_USABLE`).
- A discount never makes an order free.

**Not decided:** whether VAT on a platform-funded sale is due on the reduced price (as built) or on the full price with the platform's part as a subsidy. Ask the accountant before going live, and whether a commission invoice must show the full commission with the discount beside it. A chargeback does not reverse the memo entry.

## API

Under `/api/v1`. Money is a string in (`"100.00"`), `{minor, amount}` out.

Client (logged in, 30 requests a minute):

- `POST client/coupons/check` `{code, amount, target?}`: what the code would give for this amount (before VAT). Answers `code`, `currency`, `amount`, `discount`, `total` (before VAT). It uses nothing; offers on the order and the limits at the moment of paying are checked when the order is made.

The code is then sent with the order: `coupon_code` in `POST client/bookings`, `POST client/subscriptions` and `POST client/subscriptions/{id}/pay`. It is never applied to an automatic renewal or a free trial.

Admin (`rbac.auto`: the route name is the permission; run `permissions:sync`):

- `GET|POST admin/coupons` (filters `code`, `applies_to`, `is_active`, `per_page`), `GET|PUT|DELETE admin/coupons/{coupon}`. Fields: `code`, `description?`, `kind`, `percent` or `amount`, `max_discount?`, `min_amount?`, `applies_to?`, `starts_at?`, `ends_at?`, `max_uses?`, `max_uses_per_user?`, `is_active?`. A delete keeps the uses already made.
- `GET admin/coupons/{coupon}/redemptions`: every use, newest first, given-back ones included.

Refusals carry `error_code`: `COUPON_INVALID` (unknown, off, deleted or outside its dates: one answer, so codes cannot be probed), `COUPON_WRONG_TARGET`, `COUPON_MIN_AMOUNT`, `COUPON_NO_STACKING`, `COUPON_NEEDS_ONLINE_PAYMENT`, `COUPON_NOT_USABLE` (422), `COUPON_USED_UP`, `COUPON_USER_LIMIT`, `COUPON_CHANGED`, `COUPON_ORDER_HAS_CODE` (409).

## Using a code for your own orders

```php
app(CouponTargets::class)->register('orders');                    // in a provider's boot()

$quote = app(CouponCheckout::class)->quote($code, $user, 'orders', $netMinor);
$use   = app(CouponCheckout::class)->reserve($quote, $user, 'order', $order->id, $savedGrossMinor, $vatRate);
// cancelled: release($use, 'cancelled'); paid: confirm($use, $reference), then CouponLedger::settle(...)
```

Call `reserve()` inside the order's transaction, after the order's own locks. A person's uses are counted in `coupon_user_uses`, one row per coupon and person: it is what gets locked, because a locked count over redemptions that do not exist yet deadlocks on MySQL.

## Limits (not in 0.1.0)

Codes only for new customers or for one person, a limit on the total money a coupon may cost, codes limited to one provider, service or plan, more than one code on an order, generating many codes at once, a discount on an automatic renewal, and protection against one person using several accounts.

## Tests

`php artisan test --filter=Coupon` (sqlite). The bookings and subscriptions link tests run in a project that has those modules. `CouponRaceTest` needs MySQL and is **skipped on sqlite: a skip is not a pass**; run `php artisan test -c phpunit.mysql.xml --filter=CouponRace` against an empty test database (it truncates).
