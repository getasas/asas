# Devices module (`kit/devices` 0.1.0)

Push-token devices per user. Registers one endpoint and adds the `devices` relation to `User` through the core `UserRelations` registry (`App\Support\Modules\UserRelations`).

## Install

`asas new <name> --module devices` (also part of the `standard` preset) copies this folder to `backend/modules/Devices` and runs `composer require kit/devices:@dev`. Then `php artisan migrate`.

Needs core: `App\Support\Modules\ModuleServiceProvider`, `UserRelations`, `ApiMasterRequest`.

## Endpoint

| Method and path | Route name |
|---|---|
| `POST /api/v1/client/notifications/device` (`device_id`, `device_token`, `device_type` ios/android/web) | `client.notifications.device` |

## Behaviour

- `$user->devices()` exists only when this module is installed. Core auth (login, register, logout) checks `UserRelations::has('devices')` and skips device handling without it.
- Table `devices`: `user_id`, `device_id`, `token`, `type`. The old core migration lacked `device_id` (the register endpoint could not work); this module's migration fixes that.
- The notifications module sends push to these tokens when its `push` option is `fcm`; a device is deleted when FCM says its token is unregistered.
- Push senders that need tokens should read `$user->devices` only when `UserRelations::has('devices')`.
