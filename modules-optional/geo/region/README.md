# geo-region module (`kit/geo-region` 0.1.0)

Regions of a country, translated: the 13 regions of Saudi Arabia, for example Riyadh Region. An optional geo level between country and city (see the `geo` README for all levels).

## Install

`asas new <name> --module geo-region` or, later, `asas add geo-region --project <path>`. It needs `geo`, which is installed first. Then `php artisan migrate` and `php artisan permissions:sync`.

## Tables

`regions` (`country_id`), `region_translations`. With the addresses module installed, the link in `links/addresses/` adds `addresses.region_id` (foreign key, set to null when the region is deleted).

## With geo-city

The `geo-city` module carries the link: `cities.region_id`, `City::region()`, `Region::cities()`, the `region_id` field on the city API and the sample assignment. It is copied in automatically when both are installed, in either order. Cities that existed before region was added keep `region_id` empty until an admin sets it.

## Endpoints

| Method and path | Route name |
|---|---|
| `GET /api/v1/client/regions?country_id=` (`paginate=false` for all) | `client.geo.regions` |
| `apiResource /api/v1/admin/regions` | `admin.regions.*` |

## Seed data

`RegionSeeder`: the 13 administrative regions of Saudi Arabia (Arabic and English names), called by the geo `GeoSeeder`. Safe to run twice.

## Behaviour without this module

No regions table, no `addresses.region_id`, no region routes. Cities belong straight to their country.
