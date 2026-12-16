---
description: The three API basics every backend change keeps: the response envelope, services return data, side effects after commit
---

# Laravel API basics

- Every response uses the envelope `{status, message, data}`.
- Services return data (models, arrays, values); controllers build the response.
- Side effects (events, notifications, cache changes, calls to other systems) run after the database commit.
