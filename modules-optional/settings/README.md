# Settings module (`kit/settings` 0.1.0)

Two kinds of settings:

- **App settings**: grouped key-value pairs in `app_configs` (groups like `app`, `contact`, `social`, `limits`, `ui`, `urls`), edited by admins in bulk. The groups `ui`, `limits` and `urls` are delivered to clients by `GET /api/v1/config/bootstrap`; saving settings bumps the bootstrap cache version.
- **User preferences**: the client's own `locale` and `allow_notifications`.

## Install

`asas new <name> --module settings` (also part of the `standard` preset) copies this folder to `backend/modules/Settings` and runs `composer require kit/settings:@dev`. Then `php artisan migrate` and `php artisan permissions:sync`.

Needs core: `AppConfigReaderInterface`, `BootstrapConfigService`, `VersionCounter`, `ProfileResource`, `ModuleServiceProvider`.

## Endpoints

| Method and path | Route name |
|---|---|
| `GET /api/v1/admin/settings` | `admin.settings.index` |
| `PUT /api/v1/admin/settings` (`settings: [{key, value}]`) | `admin.settings.update` |
| `GET /api/v1/client/settings` | `client.settings.view` |
| `PUT /api/v1/client/settings` (`locale`, `allow_notifications`) | `client.settings.update` |

## Usage

```php
app(\App\Contracts\Settings\AppConfigReaderInterface::class)->group('ui'); // ['primary_color' => '#1d4ed8']
```

## Seed data

`AppConfigSeeder` adds the missing keys only, so a value the admin changed survives every `db:seed`: the app name (from `APP_NAME`), an empty description, the locale and currency, empty support email, phone, WhatsApp and social links, and `ui.primary_color`. `limits` and `urls` start empty; a project adds its own keys in its own seeder.

## Behaviour without this module

The core binds `NullAppConfigReader`: every group is empty, so the bootstrap payload keeps its `ui`, `limits` and `urls` keys as empty maps. The routes and the `app_configs` table are absent.
