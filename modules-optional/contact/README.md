# Contact module (`kit/contact` 0.1.0)

Contact form messages. Guests submit through a public endpoint; admins list, read (marks as read), reply and delete behind `rbac.auto`.

## Install

`asas new <name> --module contact` (also part of the `standard` preset) copies this folder to `backend/modules/Contact` and runs `composer require kit/contact:@dev`. Then `php artisan migrate` and `php artisan permissions:sync`.

Needs core: `User` (the replier), `BaseResource`, `BaseCRUDService`, `ApiMasterRequest`, `ModuleServiceProvider`.

## Endpoints

| Method and path | Route name |
|---|---|
| `POST /api/v1/client/contact` (name, email, phone?, subject, message) | `client.contact` |
| `GET /api/v1/admin/contact-messages`, `GET .../{id}`, `POST .../{id}/reply`, `DELETE .../{id}` | `admin.contact-messages.*` |

## Seed data

None: the admin inbox starts empty.

## Behaviour without this module

Nothing else in the core uses contact messages. The routes and table are absent. The `contact` group in the app config (support email, phone, whatsapp) is core settings data and stays.
