# Changelog

## 0.1.1

Migration file re-dated into the past, same order among all modules: `2026_12_16_001400` (create_coupons_tables, was `2027_01_10_000100`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

## 0.1.0

First release.

- Tables `coupons`, `coupon_redemptions`, `coupon_user_uses` (migration `2027_01_10_000100`).
- Percent (with an optional largest amount) or fixed discount, start and end, total and per-person limits, minimum order, for everything or one kind of order.
- Client check of a code; admin CRUD and the list of uses. Messages in Arabic and English.
- A use is reserved under a lock when the order is made and given back when it is cancelled, rejected or never paid.
- Options `funded-by` (platform, provider; legal) and `stacking` (off, on).
- Links: bookings (needs bookings 0.5.0) and subscriptions (needs subscriptions 0.3.0). A platform-funded discount is recorded in the ledger and follows refunds.
