# Module: notifications

In-app notifications on the database channel: an inbox for every logged-in user, a client inbox with mark-read and preferences, an admin screen to send a notification to users, and the listener that tells the admins when a new account is registered.

- **Type:** copy-in. The files in `files/` are copied into `backend/` as they are; classes stay `App\...`, for example `App\Notifications\GeneralNotification`. Nothing that already exists is overwritten.
- **Routes:** `/api/v1/notifications` (list, show, delete, `mark-all-read`, `clear-all`; named `shared.notifications.*`), `/api/v1/client/notifications` (list, `read`, `preferences`; `client.notifications.*`) and `/api/v1/admin/notifications` (list, `send`; `admin.notifications.*`). The shared and client routes load only when a layer defines the client route group (identity); the admin routes only when admin defines its group. Without them there are no open notification routes.
- **Tables:** `notifications` and `admin_notifications` come from the module's own migrations (`database/migrations`); the inbox controller, service and resource (`Shared` folders) and the inbox database channel come with it. Since 0.3.0 nothing of this lives in the template.
- **Wiring:** `SendUserRegisteredNotification` is found in `app/Listeners` and reacts to `UserRegistered`; the job queue name comes from `config/notify.php`. `NotificationsServiceProvider` (found by folder) binds the inbox database channel, which stores the id of the admin message on each row.
- **Push:** off by default (`push` option, `NOTIFICATIONS_PUSH=none`). See "Push (FCM)" below.
- **Tests:** `PushDeliveryTest` (push, fakes only), `NotifyOrchestratorTest` (who is told and what), `NotificationsListenerTest` (the listener is registered), `NotificationsContractTest` (response shape of the inbox and admin routes).

Add it later: `asas add notifications --project <path>`.

## Options

Set at install with `-Option notifications.push=fcm` (or in `.env` later). A setting read at run time; no code changes per option.

| Key | Choices | Default | Env | What it does |
|---|---|---|---|---|
| `push` | `none`, `fcm` | `none` | `NOTIFICATIONS_PUSH` | `fcm` also sends every `GeneralNotification` as push to all devices of the user. Needs the devices module (it holds the tokens). |

Push also rides along when a notification names its own channels (for example the orchestrator sends `['database']`): the option means "notifications reach the phone". One notification opts out with `'push' => false` in its payload. Only the identity `User` model is sent to (device rows belong to users). Installing with `notifications.push=fcm` without the devices module prints a warning (`W_PUSH_NO_DEVICES`) in `asas new`, `asas add` and plan checks, and `push:check` reports it as an error.

## Push (FCM)

1. Set `NOTIFICATIONS_PUSH=fcm` and `FCM_CREDENTIALS_PATH` to the Firebase service-account JSON file (kept outside git; credentials come from env only). `FCM_PROJECT_ID` is optional (the file has it).
2. Run a queue worker on the `NOTIFY_QUEUE` queue. Delivery is queued, one job (`SendPushJob`) per device token, so one bad token never blocks the others.
3. `php artisan push:check [device-token]` proves the service account (an access token is issued) and, with a token, validates one message with FCM `validate_only` (nothing is delivered).

How it behaves: our own thin client for FCM HTTP v1 (a signed JWT is exchanged for an access token cached 50 minutes; no Firebase package, nothing is loaded while the option is `none`). **Only the FCM error code `UNREGISTERED` deletes a device.** 429 and 5xx retry with backoff (5 tries); a 401 drops the cached token and retries; any other refusal (a wrong project id is a 404 without that code; `INVALID_ARGUMENT`) is logged and deletes nothing. A broken setup (missing file, a key that cannot sign, Google refusing the account) fails the job without retry and logs the reason. In tests use `app(PushManager::class)->fake()`. Another provider (APNs, Huawei) would be another `PushDriver`.

**Verified with `Http::fake` only (`PushDeliveryTest`). No Firebase account was available, so it has never run against Google. Run `push:check` once with the real service account before go-live.** Not built: topics, batching, campaigns, per-channel user preferences.
