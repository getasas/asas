# Changelog

## 0.3.1

Migration file re-dated into the past, same order among all modules: `2026_12_16_002300` (add_kind_to_categories_table, was `2027_01_20_000100`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

## 0.3.0

Lookup lists. New projects get it; a project on 0.2 keeps working as it is (every old row becomes the `general` list; the delete refusals for children and registered use are the only change of behaviour, and `delete-unregistered=allow` keeps the plain delete when nothing is registered).

- A `kind` column (new migration `2027_01_20_000100`, default `general`, indexed with `is_active` and `sort_order`); `sort_order` widened from tiny to unsigned integer. The shipped migration is untouched.
- Option `kinds` (`CATEGORIES_KINDS`, default `general`): the lists of the project, in `config/categories.php`; the admin can only use a declared list; the list of an item does not change; a child is in its parent's list.
- Public `GET /api/v1/client/categories?kind=&parent_id=&ids[]=`: active items of a list in order, no sign-in (`ids` also returns those items when turned off).
- Admin: `GET categories/kinds`, `PUT categories/reorder`, `filters[kind]=`; a new item goes last; `kind` in the resources.
- No delete while in use: children and `App\Support\Categories\CategoryUsage` registrations (`column()`, `using()`), checked in a transaction on a locked row; `App\Exceptions\CategoryException` with Arabic lines.
- Option `delete-unregistered` (`CATEGORIES_DELETE_UNREGISTERED`): `allow` (default) or `refuse` when nothing registered for the list.
- Behaviour change: deleting an item with sub-items used to delete the sub-items too (cascade); it is now refused (`CATEGORY_HAS_CHILDREN`) and the admin deletes the sub-items first or turns the item off.
- Link `links/bookings`: `booking_services.category_id` counts as a use of an item of the `general` list.
- Tests: `CategoryListsTest`, `CategoriesBookingsLinkTest`, a second Arabic test. Written; run in a throwaway project (see the report).


## 0.2.0

Messages in Arabic and English (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7). New projects only.

- Every field name of the module has its Arabic line in `lang/modules/categories/ar.json` (6 lines), loaded by the shell's `CoreServiceProvider`. Its answers use the shell's lines.
- The translated fields are named with one sentence each (`Name (:locale)`, `Slug (:locale)`) instead of a translated word glued to the locale (same English text).
- New test `CategoriesArabicTest` (a wrong parent refused with the Arabic field name). Written, not run.

## 0.1.4

- `CategorySeeder` and `CategoriesServiceProvider` (which only registered it) are removed: they put five e-commerce categories in every environment. The list starts empty.

## 0.1.3

- `CategorySeeder` can run again: a sample category whose English name exists is skipped (it made duplicates on every `db:seed`).

## 0.1.2

- Extends the renamed shell bases (`BaseCRUDController`, `BaseResource`; they were `AdminBaseController` and `AdminResource`). Needs a shell from kit 2026-12-10 or later.

## 0.1.1

- Admin tests skip when the admin module is not installed.

## 0.1.0

- First release as a copy-in module, moved out of the template unchanged: model, translations, admin CRUD, request, resources, service, seeder, migration.
- Admin routes load only when the admin layer defines its route group. The seeder is registered through `Seeders` (order 40).
