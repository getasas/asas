# Module: addresses

Saved addresses of a client account: name, address line, coordinates, notes, and one default.

- **Type:** copy-in. The files in `files/` are copied into `backend/` as they are; classes stay `App\...`, for example `App\Models\Address`. Nothing that already exists is overwritten.
- **Routes:** `/api/v1/client/addresses` (list, create, show, update, delete) and `POST /api/v1/client/addresses/{id}/default`, named `client.addresses.*`. They load only when a layer defines the client route group (identity), so without identity there are no open address routes.
- **Table:** `addresses` (`user_id`, `name`, `address`, `lat`, `lng`, `notes`, `is_default`).
- **Wiring:** `AddressesServiceProvider` adds `$user->addresses` through `UserRelations`, and registers the account-deletion entry that removes a deleted account's addresses.
- **Geo:** each geo level installed with addresses (country, region, city, district) adds its `addresses.<level>_id` column, its relation and its validation, through the level's `links/addresses/`. That happens at install or later, whichever comes second. With no geo level installed, addresses has no geo fields.
- **Tests:** `tests/Feature/AddressTest.php` covers the create, list, update, default and delete flow, validation, and removal with the account.

Add it later: `asas add addresses --project <path>`, then `php artisan migrate` and `php artisan permissions:sync`.
