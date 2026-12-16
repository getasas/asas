# Changelog

## 0.2.0

Messages in Arabic and English (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7).

- Every message of the module, the bookings link included, has its Arabic line in `lang/ar.json` (loaded by `ModuleServiceProvider`); the language follows `Accept-Language`.
- The controllers name their fields in the third argument of `validate()`, so validation errors read the field name in the request language. No English message changed.
- Test: `ReviewsArabicTest`.

## 0.1.1

- Test fix: the provider-reply test moved to `links/providers/tests` (it needs providers, so it is copied only when both modules are installed); alone, reviews had a PHP fatal on the missing providers test trait.

## 0.1.0

First version.

- Reviews of a reviewed model (alias, `provider` today) after a completed source (alias, `booking` through the bookings link): one review per source and only by its customer, a creation window (`window-days`) and an edit window (`edit-hours`).
- Rating: one overall star rating (`criteria=single`, default) or one rating per active criterion the admin manages (`criteria=multi`); the overall of multi mode is the average of the criterion stars, two decimals.
- Moderation option (`moderation=publish|pending`), admin hide, unhide and approve, one reply by the provider.
- Stored averages (`review_aggregates`), recomputed under row locks on every write; `reviews:rebuild-aggregates` repairs drift. A MySQL race test is the gate.
- Public list with the stored summary, my reviews, the criteria endpoint; admin list and criteria management; provider list and reply (when providers is installed).
- Link `links/bookings/`: the booking source and the "please review" notification on `BookingCompleted` (option `ask-after-booking`).
- Not an upgrade path for anything: this is the first version.
