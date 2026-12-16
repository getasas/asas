---
description: Ship the Postman update and the web and mobile handoff notes with every API change
paths:
  - "backend/routes/**"
  - "backend/app/Http/**"
  - "backend/modules/**/routes/**"
  - "backend/modules/**/Http/**"
  - ".docs/handoffs/**"
---

# API handoff (web and mobile)

When an API slice ships or a request or response contract changes, finish the handoff in the same effort. A slice is not done until its handoff note exists; the end-of-task summary carries the same web and mobile impact in short.

## Required

1. Update the Postman collection (`postman-collection`).
2. Write or update a dated handoff note in `.docs/handoffs/`, one per slice, with a section per client: web dashboards and mobile app. Say "no action" when a client is unaffected.

## A handoff note includes

- Envelope `{status, message, data}` and common headers (`Accept`, `Accept-Language`, Bearer).
- Endpoint map by audience prefix, marking each endpoint public or token-required.
- The list query contract when the slice has lists (`api-list-query`).
- Request and response samples taken from live routes and resources, never invented.
- Permission, ownership and entitlement rules, and which fields are gated.
- Demo logins and seed data to try it (`demo-seed-data`).
- QA checklist and pointers to the backend files.

## Do not

- Document endpoints that are not registered.
- Invent routes, fields or enum values.
- Postpone the note "until later".
- Include secrets or real personal data.
