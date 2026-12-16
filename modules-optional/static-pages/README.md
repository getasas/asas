# Static pages module (`kit/static-pages` 0.1.0)

Typed static pages (about, terms, privacy policy, return policy, ...) and FAQs, both translated. Admin CRUD behind `rbac.auto`; public read endpoints cached per locale.

## Install

`asas new <name> --module static-pages` (also part of the `standard` preset) copies this folder to `backend/modules/StaticPages` and runs `composer require kit/static-pages:@dev`. Then `php artisan migrate` and `php artisan permissions:sync`.

Needs core: `Modules\Media` (page image), the `geo.context` middleware alias, `SmartCacheInterface`, `BaseCRUDController`, `BaseCRUDService`, and `App\Support\Modules\ModuleServiceProvider`.

## Endpoints

| Method and path | Route name |
|---|---|
| `GET /api/v1/client/faqs` | `client.content.faqs` |
| `GET /api/v1/client/pages/{type}` | `client.content.page` |
| `apiResource /api/v1/admin/faqs` | `admin.faqs.*` |
| `apiResource /api/v1/admin/pages` | `admin.pages.*` |

## Seed data

None: no page and no question is seeded, the kit cannot write a client's legal text. **Before launch**, create in the admin the `about_us`, `terms` and `privacy_policy` pages (`GET /api/v1/client/pages/{type}` answers 404 until a page exists and is active) and the FAQs. Page types: `about_us`, `terms`, `privacy_policy`, `warranty_policy`, `return_policy`, `shipping_policy`; the admin endpoint refuses any other. With `demo-data`, a local machine gets placeholder about and privacy pages and three questions.

## Config

None. Add `config/static-pages.php` if options appear.
