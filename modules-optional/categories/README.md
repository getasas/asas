# Module: categories (and lookup lists)

Translated items (name, description, image) with an optional parent, managed from the admin API, and several lists in one table, told apart by a `kind`: for example product categories beside a list of specialties. A project that uses one list notices no difference: every item is in the `general` list.

- **Type:** copy-in. The files in `files/` are copied into `backend/` as they are, and classes stay `App\...`, for example `App\Models\Category`. Nothing that already exists is overwritten.
- **Table:** `categories` (with `kind`, `is_active`, `sort_order`, `parent_id`) plus `category_translations`.
- **Seed data:** none. The list starts empty (with `demo-data`, a local machine gets four demo service categories).

## Lists (kinds)

- The lists of a project are the install option `kinds` (`CATEGORIES_KINDS`, default `general`; `general,specialty` adds one). `general` is always there: it is where rows made before kinds existed live, and what the app gets when it sends no kind.
- The admin can only use a declared list (a wrong one is a 422). Nobody creates a list through the API. Code can also declare one: `App\Support\Categories\CategoryKinds::declare('specialty')` in a provider's `boot()`.
- The list of an item cannot change after it is made, and a child is in its parent's list. A list removed from `kinds` while it still has items stays in the admin's `GET categories/kinds` as `declared: false`; the app gets a 404 for it.

## Order and active state

- `sort_order` is a whole number (it was a tiny number, so a list stopped at 255). A new item goes last in its list and parent.
- `PUT /api/v1/admin/categories/reorder` takes `ids` (sibling items, one list and one parent) in the order they should have and numbers them 1, 2, 3.
- An item turned off (`is_active` false) is hidden from the app's list and stays in the database, so old records that use it still read it: `GET /api/v1/client/categories?ids[]=<id>` brings the active items **and** those ids even when turned off (the item says `is_active: false`).

## The app reads a list

`GET /api/v1/client/categories?kind=specialty&parent_id=&ids[]=` returns active items of one list in order: `id, kind, name, description, image, parent_id, sort_order, is_active`. No `kind` means `general`; an unknown kind is a 404. **It needs no sign-in**, so a sign-up form or a guest home screen can read a list; it returns active items and these public fields only, and the shell's `api` rate limit (per IP) applies. It is not cached (up to 500 items, one query with the translations).

**A turned-off item is not private.** With `ids[]=<id>` the endpoint also returns turned-off items, with no sign-in, so anyone who knows or guesses an id can read the public fields of a turned-off item. Never keep a draft or a secret in an item because it is turned off.

## No delete while in use

Deleting an item is refused (422, `CATEGORY_HAS_CHILDREN` or `CATEGORY_IN_USE`, in Arabic or English, with "turn it off instead") when it has sub-items or when code registered that it uses it. Categories cannot know who uses its items, so a user says so in a provider's `boot()`, and categories depends on none of them:

```php
CategoryUsage::column('doctors', 'specialty_id', 'specialty');   // a column that holds an item id (any list when no third argument)
CategoryUsage::using(fn (Category $item): bool => ..., 'specialty');  // anything else
```

A table or column that does not exist is skipped, so an optional module's registration is safe when the module is missing. A kit module ships its registration in `links/<module>/`: `links/bookings` registers `booking_services.category_id` for the `general` list. The check and the delete run in one transaction on a locked row.

- **Option `delete-unregistered=allow` (default):** when nothing registered for an item's list, the delete goes through. **So an item used by code that did not register can still be deleted** and leaves orphan ids behind (the same as before this version). Register every table that stores an item id.
- **`delete-unregistered=refuse`:** a list with no registration at all cannot lose an item (the strict mode); a list with at least one registration is checked normally.

## Routes

- `GET /api/v1/client/categories` public, see above.
- `GET|POST /api/v1/admin/categories`, `GET|PUT|DELETE /api/v1/admin/categories/{id}`, `GET /api/v1/admin/categories/kinds`, `PUT /api/v1/admin/categories/reorder`, named `admin.categories.*`; `filters[kind]=specialty` lists one list. The permissions come from the route names (`php artisan permissions:sync`). The admin routes load only when the admin layer defines its route group.

## Tests

`tests/Feature/CategoryTest.php` (CRUD cycle, permissions, resources), `CategoryListsTest.php` (lists, order, the public list, delete refusals in both option values), `CategoriesArabicTest.php`, and the link test `CategoriesBookingsLinkTest` when bookings is installed.

Add it later: `asas add categories --project <path>`, then `php artisan migrate` and `php artisan permissions:sync`. A project that has version 0.2 and gets the new files by hand needs the new migration `2026_12_16_002300_add_kind_to_categories_table.php` (all old rows become `general`).
