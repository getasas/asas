---
description: List endpoints support search, filters, sorting and pagination through one shared helper
paths:
  - "backend/routes/**"
  - "backend/app/Http/**"
  - "backend/modules/**/routes/**"
  - "backend/modules/**/Http/**"
---

# API list query contract

Every list endpoint supports the same knobs through shared helpers. Do not invent a second dialect per module.

| Knob | Query | Rule |
|---|---|---|
| Search | `search` | Free text over fields the module whitelists |
| Filters | `filters[field]=value` | Whitelisted fields only; unknown keys ignored |
| Sort | `sort[field]=asc\|desc` | Whitelisted fields; module default sort; stable `id` tie-breaker |
| Pagination | `page`, `per_page` | On by default; `per_page` default 15, capped at 100 |

- `paginate=0` returns the full collection without page `meta` only where the module allows it; cap or refuse it on large tables.
- Escape `%`, `_` and `\` in LIKE input.
- Validate query input in a form request; reject bad types with the standard validation error.
- Paginated response: `data` plus `meta` (`current_page`, `last_page`, `per_page`, `total`, `from`, `to`).
- Apply domain scopes first (ownership, status, audience), then search, filters and sort.
- Gate restricted fields in the resource, not through a separate endpoint.
- Eager load what the resource reads to avoid N+1.
- Exceptions need the user's approval.
