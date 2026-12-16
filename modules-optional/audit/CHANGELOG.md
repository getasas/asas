# Changelog

## 0.2.0

Arabic and English messages (2026-12-14). Council: `docs/pieces/council/2026-12-13-arabic-text.md`. New projects only.

- The listing message has its Arabic line in `lang/ar.json`, loaded by `ModuleServiceProvider`. The English sentence stays the key; the language comes from `Accept-Language`, then `APP_LOCALE`.
- No English text changed.
- Tests: new `AuditArabicTest` (1). Written, not run.

## 0.1.2

- Needs the identity module (`depends`): it keeps a key to `users` or uses the User model. Tests skip when identity is absent.

## 0.1.1

- Admin tests skip when the admin module is not installed.

## 0.1.0

- Extracted from the core: `AuditLog` model, the database-backed `AuditService`, `audit:prune` (`AuditRetentionCommand`), the admin listing (`admin.audit-logs.index`), `config/audit.php` and the `audit_logs` migration. Same URL, route name and permission name as before.
- The core keeps the `AuditServiceInterface` contract, the `AuditChange` and `AfterDelete` pipeline pipes and a no-op `NullAuditService` (bound with `bindIf`). This module binds the real service, so callers (`app(AuditServiceInterface::class)->logAdminAction(...)`, `logChange`, `logDeletion`) keep the same API with or without the module.
- Migration timestamp prefix `2026_11_25_0007xx`.
