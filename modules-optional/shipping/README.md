# Shipping module (`kit/shipping` 0.2.0)

Shipping zones: translated name and slug, shipping cost, delivery ETA (min and max days), active flag, the country of the zone and the cities it delivers to. Admin CRUD behind `rbac.auto`.

## Install

In the `standard` preset, or `asas new <name> --module shipping`. It needs `geo-city` (and so `geo`), installed first. Then `php artisan migrate` and `php artisan permissions:sync`.

## Tables

`shipping_zones` (`country_id`), `shipping_zone_translations`; adds `cities.shipping_zone_id` (foreign key, set to null when the zone is deleted).

## Endpoints

| Method and path | Route name |
|---|---|
| `apiResource /api/v1/admin/shipping-zones`; `city_ids` (cities of the zone's country) sets the zone's cities | `admin.shipping-zones.*` |

## Seed data

`ShippingZoneSeeder`: five Saudi zones (Central, Western, Eastern, Southern, Northern) with their cities. The core `DatabaseSeeder` runs it after the geo seeders.

## Level

Zones attach to cities. Pricing by district is not built; it would be a link to `geo-district` when a client needs it.

## Behaviour without this module

Nothing in the core uses shipping zones. Cities have no `shipping_zone_id`.
