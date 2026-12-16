# geo-city module (`kit/geo-city` 0.1.0)

Cities of a country, translated: Riyadh, Jeddah and Dammam in Saudi Arabia. A geo level below country (see the `geo` README for all levels).

## Install

In the `standard` preset, or `asas new <name> --module geo-city`, or later `asas add geo-city --project <path>`. It needs `geo`, which is installed first. Then `php artisan migrate` and `php artisan permissions:sync`.

## Tables

`cities` (`country_id`), `city_translations`. With the addresses module installed, the link in `links/addresses/` adds `addresses.city_id` (foreign key, set to null when the city is deleted).

## Link with geo-region

`links/geo-region/` is copied into this module by the kit when `geo-region` is installed too, in either order. It adds:

- `cities.region_id`, a foreign key set to null when the region is deleted;
- `City::region()` and `Region::cities()`;
- `region_id` on the admin city API (the region must be in the city's country) and the `region_id` filter on `GET /client/cities`;
- `CityRegionSeeder`, which puts the sample cities in their regions;
- `CityRegionLinkTest`.

Without geo-region, a city belongs straight to its country and none of this exists. Cities created before region was added keep `region_id` empty until an admin sets it.

## Endpoints

| Method and path | Route name |
|---|---|
| `GET /api/v1/client/cities?country_id=` (`region_id=` with the link, `paginate=false` for all) | `client.geo.cities` |
| `apiResource /api/v1/admin/cities` | `admin.cities.*` |

## Seed data

`CitySeeder`: 19 Saudi cities (the 13 regional capitals plus Jeddah, Taif, Al Khobar, Al Hofuf, Jubail and Khamis Mushait), called by the geo `GeoSeeder`. Safe to run twice.

## Behaviour without this module

No cities table, no `addresses.city_id`, no city routes. `geo-district` and `shipping` need this module.
