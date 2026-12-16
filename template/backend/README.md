# Backend

The Laravel 13 API of this project, started with Asas. It answers JSON under `/api/v1/` (`admin`, `client` and, with the marketplace modules, `provider` routes), logs in with JWT and ships what every API needs: roles and permissions, caching, an audit trail, scheduled tasks, Arabic and English messages. The features a project chooses (sign-in, bookings, payments and the rest) are modules in `modules/`; `.docs/kit/kit.profile.json` lists the ones installed.

## Quick Start

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

## Architecture

See [.docs/ARCHITECTURE.md](../.docs/ARCHITECTURE.md) in the project folder (beside `backend/`) for the full technical documentation.

## Key Features

- **Clean Architecture** — Concentric layers with inward dependencies
- **CQRS-Light** — Separated read (Query) and write (Command) services
- **Pipeline Pattern** — Composable save/delete/index operations
- **Whitelisted lists** — `sort` uses only the model's `$sortableFields` (or `$searchableFields`), unknown fields are ignored, direction is asc or desc; `toggle()` flips only the service's `$toggleable` columns
- **RBAC** — Hierarchical roles with route-based auto-checking
- **Smart Caching** — Version-counter automatic invalidation
- **Feature Flags** — Targeted toggles with zero-DB evaluation
- **Geo System** — Request-scoped context (country, currency, coordinates)
- **Audit Trail** — Automatic model change tracking
- **Resilience** — Circuit breaker, idempotency middleware
- **API rate limit** — `throttle:api` on every `api` route: `API_RATE_LIMIT` per minute (default 120) per user, or per IP for guests; webhooks exempt (they keep their own limit); a 429 carries `Retry-After`
- **Uploads** — `POST /api/v1/client/upload` and `/api/v1/media` need login; `MEDIA_PUBLIC_UPLOAD=true` opens `client/upload` to guests at `MEDIA_GUEST_UPLOAD_LIMIT` per hour per IP (default 10)
- **Observability** — Correlation IDs, performance monitoring
- **SMS drivers** — `SmsDriver` contract with `log` and `fake` drivers, delivery log, phone codes sent through it; add a provider in about 30 lines (see `config/sms.php`)
- **Account deletion** — `DELETE /api/v1/client/profile` anonymises, frees email/phone, soft-deletes; modules add erasers through `AccountEraser`; `users:purge-deleted` removes it for good after 30 days
- **Scheduled tasks** — one list in `bootstrap/app.php`, each task one-server, no-overlap, failure-logged (`php artisan schedule:list`)
- **API Versioning** — v1/v2 ready, client/admin separated
- **Code Generators** — `make:action`, `make:query`, `make:command-service`, `make:value-object`

## API Documentation

Generate the Postman collection:

```bash
php artisan postman:generate
```

The collection lives in the project `.docs/` folder beside `backend/`. Hand fixes (bodies, token scripts) go in `.docs/postman-overlay.json`, applied on every run. Output: `.docs/<project>.postman_collection.json` (a fresh clone of the template has `.docs/postman-collection.json`) — import into Postman.

## Routes

| Side | Prefix | Endpoints |
|------|--------|-----------|
| Admin | `/api/v1/admin/` | Auth, Profile, Users, Roles, Categories, FAQs, Pages, Sliders, Countries, Cities, Settings, Feature Flags, Notifications, Audit, Dashboard |
| Client | `/api/v1/client/` | Auth, Profile, Settings, Notifications, Addresses, Wallet, Search, Upload, Contact, Content, Geo |
| Shared | `/api/v1/` | Health, Bootstrap Config, Media (`/api/v1/media`, login) |

## Tech Stack

- PHP 8.3+
- Laravel 13
- JWT (tymon/jwt-auth)
- Redis (caching, event bus, analytics buffer)
- MySQL/PostgreSQL

## License

This project's licence is yours to choose. Asas puts no condition on the projects it creates.
