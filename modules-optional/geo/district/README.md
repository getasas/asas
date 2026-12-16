# geo-district module (`kit/geo-district` 0.1.0)

Districts of a city, translated: Al Olaya in Riyadh, Al Hamra in Jeddah. The lowest geo level (see the `geo` README for all levels).

## Install

In the `standard` preset, or `asas new <name> --module geo-district`, or later `asas add geo-district --project <path>`. It needs `geo-city` (and so `geo`), installed first. Then `php artisan migrate` and `php artisan permissions:sync`.

## Tables

`districts` (`city_id`), `district_translations`. With the addresses module installed, the link in `links/addresses/` adds `addresses.district_id` (foreign key, set to null when the district is deleted).

## Endpoints

| Method and path | Route name |
|---|---|
| `GET /api/v1/client/districts?city_id=` (`paginate=false` for all) | `client.geo.districts` |
| `apiResource /api/v1/admin/districts` | `admin.districts.*` |

## Seed data

`DistrictSeeder`: a small sample of districts for Riyadh (5) and Jeddah (4), called by the geo `GeoSeeder`. The client fills the rest. Safe to run twice.

## Behaviour without this module

No districts table, no `addresses.district_id`, no district routes.
