---
description: Finish each vertical API slice end to end before starting another domain
---

# Vertical slice

- Do not leave half-built modules (schema only, no endpoints) while starting another domain.
- A slice is one job, not a whole domain forever. Do not bundle a whole domain unless asked.
- Flow: discuss, docs, schema (approved), migration, model, factory, seeder, then the endpoints of that slice.

## Done means

- Routes on the correct audience prefix, in the public or authenticated group.
- Form requests and thin controllers; services hold the logic.
- Messages translated in every supported locale.
- Feature tests: envelope, auth boundary, ownership or permission boundary, happy path.
- Demo seeder still covers the module (`demo-seed-data`).
- `.docs/current-status.md` updated.

Schema only is allowed as a short approved gate, then finish the slice in the same effort.
