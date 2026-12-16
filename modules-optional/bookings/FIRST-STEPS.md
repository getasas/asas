# Your first booking, step by step

A customer signs up, finds a provider, books a time, pays and reviews. Every call below was run against a project made by Asas with `bookings`, `payments` (stub gateway), `reviews` and `demo-data`. The same bodies are in the Postman file (`.docs/<project>.postman_collection.json`, made by `php artisan postman:generate`).

## Before you start

In `backend/`, with the database ready (`php artisan migrate --seed`):

1. `php artisan serve` (the API is at `http://localhost:8000/api/v1`).
2. **`php artisan queue:work`** in a second terminal. The sign-up code and the notifications go through the queue: with no worker nothing arrives.
3. With the `demo-data` module, `migrate --seed` also added providers with services and opening hours. Without it, a provider has to apply, be approved by an admin and add services and hours first (see the `providers` and `bookings` guides).

Every request sends `Accept: application/json`. `Content-Type: application/json` goes with a body. Add `Accept-Language: en` for English messages (Arabic is the default).

## 1. Sign up and get the code

```
POST /client/auth/register
{"full_name":"Sara","email":"sara@example.com","phone":"512345678","phone_code":"966","password":"Password123!","password_confirmation":"Password123!"}
```

The answer holds a `verification_token`. By default (`IDENTITY_LOGIN_FIELD=both`) you may give an email, a phone or both: a code goes to the email if there is one, otherwise to the phone.

**Where the code is on your machine.** Mail and SMS use the `log` drivers, so a code is written to `backend/storage/logs/laravel.log` once the queue worker has handled it (look for `Your verification code is` for a phone, the mail text for an email). While `APP_ENV=local`, `VERIFICATION_FIXED_CODE=111111` in `.env` makes every code `111111`; it is ignored in production.

```
POST /client/auth/verify
{"login":"sara@example.com","code":"111111","token":"<verification_token>"}
```

The answer carries `token`: send it as `Authorization: Bearer <token>` on every call below. Later, `POST /client/auth/login` `{"login":"sara@example.com","password":"Password123!"}` gives a new one.

## 2. Find a provider

```
GET /client/provider-directory?q=barber&per_page=10     (no login needed)
GET /client/provider-directory/1
```

Only active providers are listed, with public data only (`id`, `name_ar`, `name_en`, descriptions, `logo`). The list is `{items, meta:{page, per_page, total, last_page}}`. Note: `client/providers` is a different route, the provider memberships of the signed-in user.

## 3. Services and times

```
GET /client/bookings/services?provider_id=1
GET /client/bookings/slots?provider_id=1&date=2026-12-18&service_ids[]=1
```

`slots` are the start times that are free for that date and those services, in the provider's time zone (`BOOKINGS_TIMEZONE`, Riyadh by default). A date with no opening hours or a day off has no slots.

## 4. Book

```
POST /client/bookings
{"provider_id":1,"service_ids":[1],"starts_at":"2026-12-18T16:00:00+03:00"}
```

Use a time from `slots`. The answer is `201`; `409` means somebody took the slot first. What the status is depends on the payment option (`BOOKINGS_PAYMENT`):

- `at-venue` (default) or `none`: `requested`, and the provider accepts or rejects it (`BOOKINGS_ACCEPT=auto` accepts at once).
- `online`: `awaiting_payment`, with `payment.redirect_url`. The slot is held for a few minutes (`hold_expires_at`). After the payment succeeds it becomes `requested`.

## 5. Pay with the stub gateway (`BOOKINGS_PAYMENT=online` only)

The stub moves no money and no page comes back to confirm. In local development mark the payment as paid yourself, with the `payment.id` from the booking:

```
php artisan payments:stub-pay 1
```

(`--status=authorized` or `--status=failed` try the other outcomes.) The command exists only when `APP_ENV` is `local` or `testing`; it is not listed and refuses to run anywhere else. Then `GET /client/bookings/{id}` shows `requested`.

## 6. The provider accepts and does the work

Sign in as the provider owner (`owner1@demo.test`, the password is in `.docs/private/demo-logins.md`), then, for provider `1` and booking `12`:

```
GET  /provider/1/bookings?status=requested
POST /provider/1/bookings/12/accept
POST /provider/1/bookings/12/start
POST /provider/1/bookings/12/complete
```

`start` is allowed `BOOKINGS_START_EARLY_MINUTES` before the start time and `complete` only after it. To try this today without waiting for the day, move the booking into the past on your local database:

```
php artisan tinker --execute='DB::table("bookings")->where("id",12)->update(["starts_at"=>now()->subHours(3),"ends_at"=>now()->subHours(3)->addMinutes(30)]);'
```

## 7. Review (needs the `reviews` module)

Only the customer of a completed booking can review it, once:

```
POST /client/reviews
{"source_type":"booking","source_id":12,"stars":5,"comment":"Great service"}
GET  /client/reviews?reviewable_type=provider&reviewable_id=1      (public)
```

## If something fails

- `401`: the token is missing or expired (they last an hour; log in again).
- `422`: the answer lists the fields; each message names the field.
- `409` on booking: the slot is gone; ask `slots` again.
- No code arrives: the queue worker is not running, or look in `storage/logs/laravel.log`.
