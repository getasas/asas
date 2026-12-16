# Geo module (`kit/geo` 0.2.0)

Countries (translated), the root of the places of a project. A country carries phone code and length, currency, nationality and a flag image.

## The geo levels

Each level is its own module. Picking one pulls in its parents.

| Module | Level | Example (Saudi Arabia) | Needs |
|---|---|---|---|
| `geo` | country | Saudi Arabia | - |
| `geo-region` | region | Riyadh Region / Makkah Region | `geo` |
| `geo-city` | city | Riyadh, Jeddah | `geo` |
| `geo-district` | district | Al Olaya / Al Hamra | `geo-city` |

- **Region is optional.** Without it a city belongs straight to its country. With it a city also has a region; the `geo-city` module brings that link itself (see its README).
- **Usual set:** `geo`, `geo-city` and `geo-district` (the `standard` preset).
- **A level not picked leaves nothing:** no files, tables, columns or routes.
- **Add a level later:** `asas add geo-region --project <path>`, then `php artisan migrate`.
- **Removing a level is not supported.**

## Install

`asas new` (in the `standard` preset) or `asas add geo`. Then `php artisan migrate` and `php artisan permissions:sync`.

Needs core: `Modules\Media` (flag), the `geo.context` middleware alias, `BaseCRUDController`, `BaseCRUDService`, `ModuleServiceProvider`, `ModelRelations`.

## Tables

`countries`, `country_translations`. With the addresses module installed, the link in `links/addresses/` adds `addresses.country_id` (foreign key, set to null when the country is deleted).

## Endpoints

| Method and path | Route name |
|---|---|
| `GET /api/v1/client/countries` (`paginate=false` for all) | `client.geo.countries` |
| `apiResource /api/v1/admin/countries` | `admin.countries.*` |

## Behaviour without this module

- The `geo.context` middleware (request country and currency from header, profile, IP or config) is core plumbing and does not use these tables.
- Login and profile payloads return `country: null`.
- Addresses have no geo columns and the address request has no geo fields.

## Seed data

`GeoSeeder` seeds every installed level in order (`CountrySeeder`: Saudi Arabia only, then the level seeders that exist). The core `DatabaseSeeder` calls it. Saudi Arabia only for now (a seam: another country is added by the project). The 13 regions and the main cities are seeded; districts are a small Riyadh and Jeddah sample the client fills. Running `db:seed` twice changes nothing.

## Config

None. The core `config/geo.php` configures the request context only.
