# Sliders module (`kit/sliders` 0.3.0)

The banners of an app ("Home banners"): title, subtitle, one image, sort order, on/off, with:

- **Dates:** optional `starts_at` and `ends_at`, both included, sent with any offset and stored in the app's timezone.
- **Audience:** `all` (default), `guests`, `clients`. The public list has no login: `clients` means a valid client token was sent. An expired token, a staff token or no token counts as a guest. Without the identity module `clients` is refused.
- **Placement:** where in the app. `SLIDERS_PLACEMENTS=home,category` sets the list (`home` is always in it). A request without `?placement=` gets `home`; an unknown one gets an empty list.
- **Click:** a web `link` (http or https), or `target_type` + `target_id` (an app record), never both. Types: `provider` (providers installed), `offer` (offers installed). A banner whose record is gone or hidden (suspended provider, expired offer) is not shown. The app should ignore a type it does not know.
- **Provider banners** (option `provider-banners`, off): see below.

## Endpoints

| Method and path | Route name |
|---|---|
| `GET /api/v1/client/sliders?placement=&provider_id=` | `client.content.sliders` |
| `apiResource /api/v1/admin/sliders` | `admin.sliders.*` |
| `GET, POST /api/v1/provider/{provider}/banners`, `GET, PUT, DELETE .../{banner}` | `provider.banners.*` |

The public list: platform banners first, then providers', each by `sort_order` and then newest. Each item has `id, title, subtitle, link, image, sort_order, is_active, placement, audience, starts_at, ends_at, provider_id, target` (`{type, id}` or null), `created_at, updated_at`. The banners are cached; dates, audience, placement, target and provider are checked on every request, so a cached answer never shows an expired banner (`Cache-Control: private, no-cache`).

## Provider banners

Needs providers (which needs approvals) and `SLIDERS_PROVIDER_BANNERS=on`; while off the routes answer 404 and provider banners are hidden. Owner and manager (`banners.manage`).

- The provider sends `title`, `subtitle`, `image`, `target_type` + `target_id` (only its own provider or offer), `starts_at`, `ends_at`. No web link.
- The admin chooses `placement`, `audience` and `sort_order` with the admin endpoints. `is_active=false` is the takedown; a provider cannot change it, and can delete its banner.
- A new banner is `pending` until an admin approves it in approvals (`/api/v1/admin/approvals`, type `slider`). A rejected one keeps the reason and can be changed and sent again.
- A change to an approved banner waits as an approval request while the approved one stays up. A second change is refused (409 `APPROVAL_PENDING`) until the first is decided.
- At most 5 of a provider's banners can wait at once (`config/sliders.php`).

## Install and upgrade

A module of the kit (`asas new`, `asas add sliders`; part of the `standard` preset). Then `php artisan migrate` and `php artisan permissions:sync`.

From 0.2: `php artisan migrate` adds the columns and renames the image rows to the `slider` morph alias. The links to providers and offers are added by the kit when a module is added; a project that copies the module by hand copies `links/<module>/` too.

## Seed data

None: the list starts empty, the admin adds the banners.

## Not in this version

Banner texts and images per language, a separate mobile image, click counts, paid placement.
