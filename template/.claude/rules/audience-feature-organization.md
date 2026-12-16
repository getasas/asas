---
description: Organize application code by audience and feature; keep domain logic shared
paths:
  - "backend/app/**"
  - "backend/modules/**"
---

# Audience and feature organization

- Controllers, Form Requests, Resources and audience-specific Services use `Audience/Feature/Class.php`. Audiences come from the project (for example `Admin`, `Customer`, `General`) plus `Shared` for genuinely cross-audience code.
- Feature folders sit directly under the audience. No broad wrappers such as `Catalog` or `Content`. Create only populated folders.
- Resources are independent per audience. Do not couple audiences through a parent resource or URL-based field branches. Shared entry points select the audience resource explicitly.
- Cross-audience business logic goes in `Services/Shared/Feature/`. Do not duplicate domain behavior, ownership checks, entitlement checks or models per audience.
- Enums and other audience-independent code are grouped by feature only.
- Routes use the audience prefix (`/api/v1/{audience}/...`) with a public group and an authenticated group.
- When moving classes, update namespaces, imports, bindings, casts, jobs, factories, seeders, tests and handoff notes. Keep enum values, stored data, API contracts and authorization unchanged.
- Apply this to new and changed code. It does not authorize unrelated bulk refactors or schema changes.
