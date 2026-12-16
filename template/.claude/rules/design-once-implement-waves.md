---
description: Design cross-cutting foundations for the whole app once; implement them in waves
---

# Design once, implement in waves

For cross-cutting foundations (media, authorization and entitlement, settings, notifications, location and time zones, billing adapters):

- Design once for the whole app: name every known consumer and audience, now and later; lock the contract, data model, access rules and extension points. Record it in `.docs/decisions/`.
- Implement in waves: the foundation plus its first consumers; later modules attach to the same pipeline and API shape.
- Defaults come from the settings source, never hard-coded per module. Third-party providers sit behind an adapter; do not pick one before the user decides.
- Never design only for the next screen, or add a second upload, store or notify approach per module.
