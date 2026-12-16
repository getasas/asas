---
description: Every finished task ends with a short summary: what changed, verified, not verified, commits
---

# Handoff summary

Close every task with these parts, brief and plain:

1. **What changed:** new, changed or removed endpoints, fields, statuses, enums, messages, migrations, in plain words.
2. **Verified:** what was run and the result (test names, Pint, manual checks).
3. **Not verified:** what was not run or could not be checked, said honestly (for example "full suite not run").
4. **Commits:** the local commit list (hash and message).
5. **Needs the user:** commands to run (for example `php artisan migrate`, the delivery command), open decisions, gaps.

- When an API contract changed, add the web and mobile impact: exact keys, types, required or optional, and a short real request and response sample. Say "no action" for a client that is unaffected.
- Update `.docs/current-status.md` in the same task.
- Keep it short and in the user's language.
