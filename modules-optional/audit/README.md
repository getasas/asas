# Audit module (`kit/audit` 0.1.0)

Audit trail stored in `audit_logs`: who changed what (old and new values, sensitive fields removed), deletions and custom admin actions, with IP, user agent and correlation id. Admin listing with filters and a retention command.

## Install

`asas new <name> --module audit` (also part of the `standard` preset) copies this folder to `backend/modules/Audit` and runs `composer require kit/audit:@dev`. Then `php artisan migrate` and `php artisan permissions:sync`.

Needs core: `AuditServiceInterface`, the `AuditChange` and `AfterDelete` pipeline pipes, `ModuleServiceProvider`.

## Endpoints

| Method and path | Route name |
|---|---|
| `GET /api/v1/admin/audit-logs` (`model`, `actor_id`, `action`, `from`, `to`, `per_page`) | `admin.audit-logs.index` |

Command: `php artisan audit:prune [--days=N]`.

## Config and env

`config/audit.php` (key `audit`): `enabled` (`AUDIT_ENABLED`), `retention_days` (`AUDIT_RETENTION_DAYS`), `sensitive_fields`, `excluded_models`, `retention_per_model`.

## Usage

```php
app(\App\Contracts\Audit\AuditServiceInterface::class)->logAdminAction('user.banned', ['user_id' => 42]);
```

Saves and deletes through `BaseCRUDService` are audited automatically by the core pipeline.

## Behaviour without this module

The core binds `NullAuditService`: `logChange`, `logDeletion` and `logAdminAction` do nothing, so every caller works unchanged. The save pipe does not even queue an audit job. The route, table and `audit:prune` are absent.
