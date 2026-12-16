# 🏗 Laravel Base — Architecture Documentation

> A production-ready, enterprise-grade Laravel 13 foundation built for scalability, performance, and developer velocity.


> **Modules (Asas).** Several features described below are modules and exist only when installed. The installed set is the truth: read `.docs/kit/kit.profile.json` (preset, modules with versions, options), and the one page per installed module in the modules folder of these docs when the project has it. A feature described below whose module is not listed there is not in this project. Core code reaches them through contracts with null fallbacks (`NullAuditService`, `NullFeatureFlagService`, `NullAppConfigReader`) and registries (`UserRelations`, `ModelRelations`), so a project without a module still boots. Some route and path names in the examples below (for example Wallet, content/faqs, sliders) describe the module when it is present.

---

## Table of Contents

1. [Overview](#overview)
2. [Architecture Principles](#architecture-principles)
3. [Layer Diagram](#layer-diagram)
4. [Directory Structure](#directory-structure)
5. [Core Foundation](#core-foundation)
6. [Infrastructure Layer](#infrastructure-layer)
7. [Service Layer](#service-layer)
8. [HTTP Layer](#http-layer)
9. [Middleware Stack](#middleware-stack)
10. [API Versioning](#api-versioning)
11. [RBAC System](#rbac-system)
12. [Audit Trail](#audit-trail)
13. [Smart Caching](#smart-caching)
14. [Feature Flags](#feature-flags)
15. [Geo System](#geo-system)
16. [Resilience Patterns](#resilience-patterns)
17. [Observability](#observability)
18. [Code Generators](#code-generators)
19. [Configuration Reference](#configuration-reference)
20. [Request Lifecycle](#request-lifecycle)
21. [Extending the Base](#extending-the-base)

---

## Overview

This base project provides a complete backend architecture for API-first applications serving both **admin dashboards** and **mobile/web clients**. It implements:

| Capability | Implementation |
|-----------|----------------|
| Clean Architecture | Concentric layers with inward dependencies |
| Pipeline Pattern | Composable save/delete/index operations |
| RBAC | Hierarchical roles, route-based auto-check |
| Smart Caching | Version-counter automatic invalidation |
| Feature Flags | Targeted toggles with zero-DB evaluation |
| Resilience | Idempotency, rate limiting |
| Observability | Correlation IDs, performance monitoring |


---

## Architecture Principles

| Principle | How It's Applied |
|-----------|-----------------|
| **Dependency Inversion** | All infrastructure accessed via contracts (interfaces) |
| **Single Responsibility** | One class = one job. Pipes do one thing. |
| **Open/Closed** | Add pipes to pipeline without modifying base. Add resolvers without editing GeoContext. |
| **Interface Segregation** | Small, focused contracts. `SmartCacheInterface` has 2 methods, not 20. |
| **Don't Repeat Yourself** | Base services handle 90% of CRUD. Override hooks for the 10%. |
| **Convention over Configuration** | RBAC auto-resolves from route names. No manual permission strings. |
| **Fail-Closed** | Audit failure doesn't break saves. |

---

## Layer Diagram

```
┌─────────────────────────────────────────────────────────────────┐
│                        HTTP LAYER                                 │
│  Controllers (thin) → validate + delegate                        │
│  Middleware → auth, RBAC, geo, correlation, performance          │
│  Resources → Admin (rich) / Client (lean)                        │
└───────────────────────────────┬─────────────────────────────────┘
                                │
┌───────────────────────────────▼─────────────────────────────────┐
│                      SERVICE LAYER                                │
│  Services extend BaseCRUDService (save / delete / index)         │
└───────────────────────────────┬─────────────────────────────────┘
                                │
┌───────────────────────────────▼─────────────────────────────────┐
│                   INFRASTRUCTURE LAYER                            │
│  RBAC │ Audit │ Cache │ FeatureFlags │ Geo │ Settings            │
│  Config │ Resilience │ Observability                              │
└───────────────────────────────┬─────────────────────────────────┘
                                │
┌───────────────────────────────▼─────────────────────────────────┐
│                    CORE FOUNDATION                                │
│  Contracts │ Pipeline │ Response │ Exceptions │ BaseCRUDService   │
│  BaseCRUDController                                               │
└─────────────────────────────────────────────────────────────────┘
```

**Rule: Dependencies always point INWARD.** HTTP depends on Service, Service depends on Core. Never the reverse.

---

## Directory Structure

```
app/
├── Console/Commands/           # Artisan generators (make:crud, make:enum, ...)
├── Contracts/                  # 🔌 Interfaces for swappable services
│   ├── Audit/                  #    AuditServiceInterface
│   ├── Cache/                  #    SmartCacheInterface
│   ├── FeatureFlags/           #    FeatureFlagServiceInterface
│   ├── Geo/                    #    GeoResolverInterface, CurrencyServiceInterface
│   └── Settings/               #    settings readers
├── Core/                       # 🧱 Foundation classes
│   ├── Controller/             #    BaseCRUDController
│   ├── Exceptions/             #    DomainException hierarchy + ErrorCode constants
│   ├── Pipeline/               #    Save/ (9 pipes), Delete/ (5 pipes), Index/ (5 pipes)
│   ├── Service/                #    BaseCRUDService
│   └── Traits/                 #    shared model and service traits
├── Enums/                      # Business enumerations
├── Http/
│   ├── Controllers/Api/V1/     #    Admin/, Client/, Shared/ (Health, Bootstrap)
│   ├── Middleware/             #    ActiveMiddleware, RbacAutoCheck, SetLocale
│   ├── Requests/               #    Validation per context
│   └── Resources/              #    BaseResource and per-context resources
├── Infrastructure/             # 🔌 External integrations (swappable)
│   ├── Audit/                  #    AuditService, AuditRetentionCommand
│   ├── Cache/                  #    VersionCounter, SmartResponseCache
│   ├── Config/                 #    BootstrapConfigService
│   ├── FeatureFlags/           #    FeatureFlagService, FlagTargetingEvaluator
│   ├── Geo/                    #    GeoContext, Resolvers/ (Header, Profile, IP)
│   ├── Observability/          #    CorrelationIdMiddleware, PerformanceMonitor
│   ├── Resilience/             #    IdempotencyMiddleware
│   └── Settings/               #    settings service
├── Services/                   # 🎼 Application services (extend BaseCRUDService)
├── Providers/                  # Service providers
├── Support/                    # Registries and small helpers
├── Traits/                     # Reusable traits
├── Rules/                      # Custom validation rules
└── Helpers/                    # Global helper functions
```


---

## Core Foundation

### ApiResponse Builder

Replaces the legacy `json()` helper with a fluent, testable class.

```php
// Success with data
return ApiResponse::success($users)->message('Users retrieved')->send();

// Success with pagination
return ApiResponse::success($collection)->paginated($paginator)->send();

// Error
return ApiResponse::error('Service unavailable', 503)->meta(['error_code' => 'CIRCUIT_OPEN'])->send();

// Failure (validation)
return ApiResponse::fail('Invalid input', 422)->meta(['errors' => $errors])->send();
```

**Response envelope (always consistent):**
```json
{
    "status": "success|fail|error",
    "message": "Human-readable message",
    "data": { ... },
    "meta": { "current_page": 1, "per_page": 15, "total": 100, "last_page": 7 }
}
```

### Domain Exceptions

| Exception | HTTP | When |
|-----------|------|------|
| `EntityNotFoundException` | 404 | Model not found by ID |
| `BusinessRuleViolation` | 422 | Business rule check fails |
| `ValidationFailedException` | 422 | Domain-level validation fails |
| `InfrastructureException` | 503 | External service down |

All exceptions carry an `errorCode` string from `ErrorCode::class` for machine-readable error handling.

### Pipeline System

Operations decomposed into composable steps:

**Save Pipeline (9 pipes):**
```
BeforeSave → FillModel → SaveModel → SyncRelations → HandleMedia
           → AuditChange → InvalidateCache → DispatchEvents → AfterSave
```

**Delete Pipeline (5 pipes):**
```
BeforeDelete → DetachRelations → CleanupMedia → DeleteModel → AfterDelete
```

**Index Pipeline (5 pipes):**
```
ApplyScopes → ApplyFilters → ApplySearch → ApplySorting → ApplyPagination
```

**Customization:** Override `getSavePipes()` in your service to add, remove, or reorder pipes:

```php
protected function getSavePipes(): array
{
    return [
        BeforeSave::class,
        FillModel::class,
        SaveModel::class,
        SyncRelations::class,
        MyCustomValidation::class,  // ← added
        AfterSave::class,
        // HandleMedia removed (no media on this model)
    ];
}
```

---

## Infrastructure Layer

### Bootstrap Config Service

Single endpoint for client app initialization:

```
GET /api/v1/config/bootstrap?platform=ios&version=2.3.0
```

Returns: feature flags, UI config, version requirements, maintenance status. Cached with version-counter invalidation.

---

## Service Layer

Services extend `BaseCRUDService`, which runs the save, delete and index pipelines. `BaseCRUDController` (config-driven, no method declarations) calls the service. Generate the pair with `php artisan make:crud`.

---

## HTTP Layer

### Controller Convention

Controllers are **thin** — validate and delegate:

```php
class FeatureFlagController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate([...]);          // ← validate
        $flag = FeatureFlag::create(...);   // ← delegate
        $this->flagService->invalidate();   // ← side effect
        return ApiResponse::success($flag); // ← respond
    }
}
```

No business logic in controllers. No direct DB queries in controllers (except simple lookups). Complex operations → Services.

---

## Middleware Stack

| Middleware | Applied To | Purpose |
|-----------|-----------|---------|
| `SetLocale` | All | Set app locale from `Accept-Language` header |
| `RbacAutoCheck` | Admin routes | Auto-resolve permission from route name |
| `GeoContextMiddleware` | Client routes | Resolve country/currency/coords |
| `ActiveMiddleware` | Auth routes | Block inactive/banned users |
| `IdempotencyMiddleware` (`idempotency`, `idempotency:required`) | Client writes (POST, PUT, PATCH) | Replay the stored response for a repeated `Idempotency-Key`; 422 if the body differs, 409 while running; 5xx not stored |
| `CorrelationIdMiddleware` | All (planned) | Request tracing across logs/jobs |
| `PerformanceMonitor` | All (planned) | Duration/query/memory tracking |

---

## API Versioning

```
routes/api/v1/
├── admin.php       # All admin endpoints (prefix: /api/v1/admin)
├── client.php      # All client endpoints (prefix: /api/v1/client)
└── shared.php      # Shared endpoints (prefix: /api/v1)
```

**Adding V2:** Create `routes/api/v2/`, register in `bootstrap/app.php`. V1 routes remain untouched.

**Current endpoints (50 routes):**

| Prefix | Endpoints |
|--------|-----------|
| `/api/v1/admin/` | roles (CRUD), permissions, users, categories, feature-flags, settings, audit-logs, dashboard |
| `/api/v1/client/` | profile, addresses, notifications, wallet, search, content (faqs/pages/sliders), geo (countries/cities) |
| `/api/v1/` | health, config/bootstrap |

---

## RBAC System

### How It Works

1. Admin route has a name: `admin.orders.update`
2. `RbacAutoCheck` middleware strips prefix → `orders.update`
3. `RbacEngine` checks if user has `orders.update` OR `orders.*` permission
4. If no → HTTP 403 with `X-Missing-Permission: orders.update`

### Hierarchy

Roles can have parents. Child roles inherit all parent permissions:

```
Super Admin (level 0)
└── Manager (level 1) — inherits Super Admin permissions
    └── Editor (level 2) — inherits Manager permissions
```

### Caching

Permissions resolved once per user, cached for 1 hour. Invalidated globally on any role/permission change.

---

## Audit Trail

> Optional module `audit` (`modules/Audit`). Without it the core binds `NullAuditService` (no-op) and the notes below do not apply; callers of `AuditServiceInterface` keep working.

**Automatic** — no manual code needed. The `AuditChange` pipeline pipe captures:

| Field | Content |
|-------|---------|
| `auditable_type` | Model class (e.g., `App\Models\Order`) |
| `auditable_id` | Model primary key |
| `action` | `created`, `updated`, `deleted`, `admin_action` |
| `old_values` | Previous values (updates only) |
| `new_values` | New values |
| `actor_id` | Who made the change |
| `ip_address` | Request IP |
| `correlation_id` | Request trace ID |

**Sensitive fields excluded:** passwords, tokens, secrets (configurable in `config/audit.php`).

**Retention:** Configurable per model. Default 90 days. Run `php artisan audit:prune` daily.

---

## Smart Caching

### Version-Counter Pattern

```php
// Cache a response — auto-invalidates when products table changes
$data = app(SmartCacheInterface::class)->remember(
    'product_list',
    ['products', 'categories'],  // tables to monitor
    fn() => Product::with('category')->get(),
    ttl: 3600
);
```

**How invalidation works:**
1. Cache key includes version numbers: `product_list:abc123` (hash of table versions)
2. When a product is saved, `InvalidateCache` pipe bumps `version:table:products`
3. Next read generates a different hash → cache miss → fresh data

**Zero stale data. Zero manual `Cache::forget()` calls.**

---

## Feature Flags

```php
// Check anywhere in code (zero DB queries — cached)
if (feature('checkout_v2')) {
    // New checkout flow
}

// Targeting rules (evaluated per-request context)
// Flag enabled only for Egyptian users on iOS above version 2.0:
{
    "targeting_rules": [
        {"type": "country", "values": ["EG"]},
        {"type": "version", "min_version": "2.0.0"},
        {"type": "percentage", "value": 50, "seed": "checkout_v2"}
    ]
}
```

Admin CRUD at `/api/v1/admin/feature-flags` with toggle endpoint.

---

## Geo System

### Request-Scoped Context

Resolved once per request by `GeoContextMiddleware`:

```php
GeoContext::current()->country;    // "EG"
GeoContext::current()->currency;   // "SAR"
GeoContext::current()->latitude;   // 24.7136
GeoContext::current()->source;     // "header" | "profile" | "ip" | "default"
```

### Resolution Chain

1. **Headers** (`X-Country`, `X-City`) — trusted from mobile GPS
2. **User Profile** — authenticated user's stored location
3. **IP Geolocation** — cached per IP for 6 hours
4. **Config Default** — fallback from `config/geo.php`

---

## Resilience Patterns

### Idempotency Middleware

Prevents duplicate operations from network retries:

```
POST /api/v1/client/checkout
Idempotency-Key: abc-123-def

→ First call: processes, caches response
→ Second call (same key): returns cached response (no duplicate order)
→ Concurrent call: HTTP 409 Conflict
```

Keys scoped per user. TTL: 24 hours (configurable).

---

## Observability

### Correlation ID

Every request gets a UUID propagated through all logs, jobs, and external calls:

```
Request → Log: {"correlation_id": "abc-123", ...}
       → Job: {"correlation_id": "abc-123", ...}
       → Response header: X-Correlation-ID: abc-123
```

### Performance Monitor

Non-production headers on every response:
```
X-Duration-Ms: 42.5
```

Slow requests (>2s) logged as warnings with full context.

---

## Code Generators

| Command | Generated File |
|---------|---------------|
| `make:crud Order` | model, migration, controller, request, service and routes for one admin CRUD |
| `make:enum OrderStatus` | `app/Enums/OrderStatus.php` |

All generators produce fully documented, standards-compliant code with section separators and PHPDoc blocks.

---


## Configuration Reference

| File | Purpose | Key Settings |
|------|---------|-------------|
| `config/audit.php` | Audit trail | `enabled`, `retention_days`, `sensitive_fields`, `excluded_models` |
| `config/geo.php` | Geographic system | `default_country`, `default_currency`, `header_keys`, `hierarchy` |
| `config/resilience.php` | Fault tolerance | `idempotency_ttl` |
| `config/observability.php` | Monitoring | `slow_request_threshold` (ms) |
| `config/bootstrap.php` | Client config | `min_version.{platform}`, `maintenance.enabled/message` |

---

## Request Lifecycle

### Admin Request: "Update Category"

```
PUT /api/v1/admin/categories/5
│
├── Middleware: auth:api → active → rbac.auto
│   └── RbacAutoCheck: "admin.categories.update" → checks "categories.update" permission
│
├── Controller: CategoryController@update
│   └── Validates request
│   └── Delegates to CategoryService
│
├── Service: CategoryService->save($request, id: 5)
│   └── DB::beginTransaction()
│   └── Pipeline: BeforeSave → FillModel → SaveModel → SyncRelations → HandleMedia
│                 → AuditChange → InvalidateCache → DispatchEvents → AfterSave
│   └── DB::commit()
│
├── Pipeline side effects (automatic):
│   ├── AuditChange: logs old/new values to audit_logs table
│   ├── InvalidateCache: bumps version:table:categories counter
│   └── DispatchEvents: fires CategoryUpdated event (if defined)
│
└── Response: ApiResponse::success($data)->message('Data saved')->httpStatus(200)
```

### Client Request: "Get FAQs"

```
GET /api/v1/client/faqs
│
├── Middleware: geo.context
│   └── GeoContextMiddleware: resolves country/currency from header/IP
│
├── Controller: ContentController@faqs
│   └── SmartCacheInterface->remember('faqs:ar', ['faqs'], callback)
│       └── Cache HIT? → return cached (3ms)
│       └── Cache MISS? → query DB, cache result, return (45ms)
│
└── Response: ApiResponse::success($faqs)->message('FAQs retrieved')
```

---

## Extending the Base

### Adding a New Feature (e.g., "Orders")

```bash
# 1. Generate model, migration, controller, request, service and routes
php artisan make:crud Order

# 2. Add route files routes/api/v1/admin/<feature>.php and routes/api/v1/client/<feature>.php as needed
```

### Overriding Infrastructure in a Derived Project

```php
// In your project's AppServiceProvider:
public function register(): void
{
    // Swap the cache implementation
    $this->app->singleton(SmartCacheInterface::class, MyRedisClusterCache::class);
}
```

No base project files modified. Contract stays the same, implementation changes.

### Adding a Custom Pipeline Pipe

```php
// app/Core/Pipeline/Save/SendWebhook.php
class SendWebhook
{
    public function __invoke(array $payload, Closure $next): mixed
    {
        $result = $next($payload); // Let save complete first
        [$request, $model, $service] = $payload;

        // Fire webhook after save
        dispatch(new WebhookJob($model));

        return $result;
    }
}

// In your service:
protected function getSavePipes(): array
{
    return [
        ...parent::getSavePipes(),
        SendWebhook::class, // ← appended
    ];
}
```

---

## Database Migrations

| Migration | Table | Purpose |
|-----------|-------|---------|
| `add_rbac_hierarchy_to_roles_table` | `roles` | Adds `parent_id`, `level` for role hierarchy |
| `add_resource_action_to_permissions_table` | `permissions` | Adds `resource`, `action` for route-based RBAC |
| `create_audit_logs_table` | `audit_logs` | Model change tracking |
| `create_feature_flags_table` | `feature_flags` | Server-side feature toggles |
| `create_app_configs_table` | `app_configs` | Dynamic server-driven configuration |

---

## Environment Variables

```env
# Audit
AUDIT_ENABLED=true
AUDIT_RETENTION_DAYS=90

# Geo
# Optional: default to the project's country and currency (config/project.php)
# GEO_DEFAULT_COUNTRY=SA
# GEO_DEFAULT_CURRENCY=SAR

# Resilience
IDEMPOTENCY_TTL=86400

# Observability
SLOW_REQUEST_THRESHOLD_MS=2000

# Bootstrap
MIN_APP_VERSION_IOS=1.0.0
MIN_APP_VERSION_ANDROID=1.0.0
APP_MAINTENANCE=false
APP_MAINTENANCE_MESSAGE="Service temporarily unavailable"
```

---

## Performance Characteristics

| Scenario | Expected | How |
|----------|----------|-----|
| Cached read endpoint | 3-8ms | SmartResponseCache (version-counter) |
| Uncached read endpoint | 20-80ms | Direct DB with pipeline |
| Write endpoint (admin) | 30-100ms | Transaction + pipeline + audit |
| Feature flag check | <0.1ms | In-memory cache (loaded once per 5 min) |
| RBAC permission check | <0.1ms | Per-request cache (loaded once per session) |
| GeoIP resolution | 0ms (cached) | 6-hour IP cache |

---

*Generated from Laravel Base — July 2025*
