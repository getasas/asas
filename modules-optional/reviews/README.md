# reviews 0.1.0

Ratings and reviews. A customer rates a **reviewed model** (a provider) after a **completed source** (a booking): stars, an optional comment, one review per source. The module stores the averages so lists and search can sort by rating without counting.

Depends on `identity` only. Providers, bookings and notifications are optional integrations.

## Words

- **Reviewed model (`reviewable`)**: what is rated, a morph alias and an id (`provider` 12).
- **Source**: what makes the review possible (`booking` 345). The source says who the customer is, what is reviewed and when it was completed. A source is a class that implements `Modules\Reviews\Contracts\ReviewSource` and registers with `ReviewSources::register()`. The bookings link ships one.

## Options (install options, all in `.env`)

| Option | Values (default first) | Meaning |
|---|---|---|
| `criteria` | single, multi | One overall star rating, or one rating per criterion the admin manages (the overall is their average) |
| `moderation` | publish, pending | Visible at once, or hidden until an admin approves (a changed comment of a published review goes back to pending) |
| `window-days` | 30, 7, 14, 90, none | Days after completion in which the source can be reviewed |
| `edit-hours` | 48, off, 24, 168 | Hours after writing in which the author can edit |
| `ask-after-booking` | on, off | The customer gets an inbox notification when a booking is completed (needs the bookings link and notifications) |

A bad value stops the app at boot with the reason.

## API

Public (no login, throttled): `GET /api/v1/client/reviews?reviewable_type=provider&reviewable_id=12` (published reviews, newest first, with `summary` = count, average and per-criterion averages from the stored rows; the author shows as a first name); `GET /api/v1/client/reviews/criteria` (`mode` and the active criteria: what the form asks).

Author (login): `POST /client/reviews` with `source_type` + `source_id`, `stars` (single) or `scores` `{criterion_key: stars}` (multi, every active criterion) and `comment`; `PUT /client/reviews/{id}`; `DELETE /client/reviews/{id}`; `GET /client/reviews/mine`.

Provider (needs providers; owner and manager hold `reviews.reply`): `GET /provider/{provider}/reviews`, `POST /provider/{provider}/reviews/{review}/reply {text}` once, no edit.

Admin (`rbac.auto`: the route name is the permission): `admin.reviews.index|show|hide|unhide|approve`, `admin.review-criteria.index|store|update`.

Refusals carry a code (`error_code`): `REVIEW_NOT_YOUR_SOURCE` 403, `REVIEW_SOURCE_NOT_FOUND` 404, `REVIEW_SOURCE_NOT_COMPLETED` 422, `REVIEW_WINDOW_CLOSED` 422, `REVIEW_ALREADY_EXISTS` 409, `REVIEW_EDIT_CLOSED` 403, `REVIEW_INVALID_SCORES` 422, `REVIEW_NO_CRITERIA` 422, `REVIEW_ALREADY_REPLIED` 409, `REVIEW_NOT_PUBLISHED` 409, `REVIEW_ILLEGAL_MOVE` 409.

## Rules worth knowing

- **One review per source**, kept by one unique key string. A **deleted** review keeps its key: the customer cannot delete and write again to change the average.
- **Averages** are recomputed from the published reviews inside the same transaction as every write, under locks on the aggregate rows (fixed order, rows made before the transaction). Hidden, pending and deleted reviews never count. Each criterion's average divides by its own count, so adding a criterion later does not distort old reviews. `php artisan reviews:rebuild-aggregates [type] [id]` repairs a manual edit of the tables.
- **Criteria are deactivated, never deleted**; old scores keep their meaning. A review made before a criterion existed has no score for it.
- **Reply**: once, by the reviewed provider, on a published review; hiding the review hides the reply. There is no edit and no admin removal of a reply alone (hide the review).
- **Account deletion** keeps the stars (the averages stay true) and clears the comment, the personal part; the user row itself is anonymised by the core.
- **A review without a source** (a product, say) is refused unless its type is listed in `config('reviews.direct_types')` and mapped in the morph map; then it is one review per author.

## Links

`links/bookings/` (copied in when both modules are installed): `BookingReviewSource` (a booking is completed when its status is `completed`; the review is of the booking's provider; the window counts from `completed_at`) and `AskForReview` (the notification). A link is copied once and never overwritten: a later version of the link needs a manual merge, as for every link in the kit.

## Tests

`php artisan test --filter=Reviews` (sqlite). `ReviewsRaceTest` needs MySQL (parallel writers: create, hide, edit, delete, a duplicate review): on sqlite it is **skipped, and a skip is not a pass**. Run it with `php artisan test -c phpunit.mysql.xml --filter=ReviewsRace` against an empty database.

## Limits (not built)

Reports of abuse (a user-reports module), a word filter, helpful votes, photos, per-type criteria, Bayesian ranking, a summary for many ids at once, a summary field on the provider's own resource, an admin menu entry, admin removal of a reply, comments in several languages. Recompute is one query per criterion over the target's published reviews: fine for a provider with thousands of reviews, not for a target with hundreds of thousands (switch the aggregator to increments there).
