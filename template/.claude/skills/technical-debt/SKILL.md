---
name: technical-debt
description: "Audit this Laravel API for technical debt and rank it by impact and effort. Use when asked to 'find tech debt', 'what should we refactor first', 'audit the code health', or when planning a clean-up. Reports only; changes no code."
---

# Technical debt audit

Find it, prove it, rank it. Do not fix anything unless asked. Scope is the paths the user names, else `backend/` without `vendor`.

## Check

| Area | Look for | How |
|---|---|---|
| Security | secrets in code or history; routes without auth, permission or owner scoping; input without a FormRequest; login without a limit | `laravel-security`, `php artisan route:list`, grep |
| Dead code | classes, routes, config keys, events and commands nothing calls | search each name; an event with no listener, a command not scheduled |
| Design | queries or logic in controllers; services returning responses; side effects inside a transaction; duplicated blocks; very large classes | read the largest files first |
| Data | missing index or foreign key; `get()` with no limit; N+1 on list endpoints; money as float | migrations, list services |
| Tests | main paths with no test; skipped tests; tests that assert nothing | `backend/tests`, `modules/*/tests` |
| Dependencies | advisories; abandoned or very old packages | `composer audit`, `composer outdated --direct` |
| Operations | `.env.example` missing keys; no retention for growing tables; jobs with no failure handling | `php artisan check:production`, `schedule:list` |
| Docs | docs and Postman that disagree with the routes; old TODO and FIXME | compare, grep |

## Rules

- Every item cites `file:line` or a command output you actually saw. A suspicion goes under "Needs checking".
- Do not list style that Pint fixes.
- Never read `.env` files.
- Do not run the test suite or change the database unless asked.

## Report

```
| # | Area | What is wrong | Where | Impact | Effort | Priority |
```

Impact: low, medium, high, critical. Effort: S (under a day), M (days), L (over a week, split it). Priority: critical first, then high, cheapest first inside each. End with the three to do first and why, and what you did not check.

---

_Based on `technical-debt` from the agent-skills collection by Asyraf Hussin (MIT, https://github.com/AsyrafHussin/agent-skills), rewritten for this kit. Licence texts: Asas, `THIRD-PARTY-NOTICES.md`._
