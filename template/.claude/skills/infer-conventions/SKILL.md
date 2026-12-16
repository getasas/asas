---
name: infer-conventions
description: "Explicit invocation only (never auto-run): learn the real conventions of the existing code before adding code to an unfamiliar area, and report them. Use only when the user says 'infer conventions', 'learn the conventions of this code' or similar."
disable-model-invocation: true
---

# Infer Conventions

Learn how this codebase actually writes Laravel, so new code matches it. You document reality; you do not improve it, judge it or propose a better pattern.

## Ground rules

- **Majority style is the convention.** If the code validates in FormRequests everywhere, that is the rule.
- **Read the written rules first:** `CLAUDE.md`, `.docs/ARCHITECTURE.md`, `.claude/rules/`. A dimension they already cover is skipped; do not duplicate it.
- **Evidence or silence.** A convention needs at least 3 consistent examples and no meaningful rival. Mixed styles are a **conflict**: report the split, never pick a winner.
- **Decisions, not defaults.** Record only choices a competent agent would not make unprompted. Skip framework defaults and anything Pint already enforces.
- **No invention.** If there is too little code to tell, say "not enough code to infer yet".

## Process

1. **Orient.** Read `composer.json`, `pint.json`, `phpunit.xml`, `routes/api/v1/*.php`, and list every folder under `app/` and `modules/`. Note each non-default folder and what pattern it stands for.
2. **Sweep these dimensions**, sampling files with Grep and reading a few representative ones. Give each one verdict: pattern, conflict, default, no signal, already recorded.
   - Controllers: base class, thin or config-driven, how responses are built.
   - Services: split (query vs command vs CRUD), what they return, transactions, hooks.
   - Requests: base class, where rules live, naming, how attributes and messages are written.
   - Models: traits, `$fillable` vs `$guarded`, translations, media, whitelists for search/sort/filter, casts style.
   - Resources and the response envelope.
   - Routes: file per audience, naming scheme, middleware groups, route names that drive permissions.
   - Enums, value objects, actions, DTOs: where they live and how they are invoked.
   - Migrations and seeders: naming, soft deletes, indexes, idempotence.
   - Jobs, events, notifications, observers: how side effects are triggered.
   - Tests: location, naming, helpers, factories, assertions on the envelope.
   - Errors and exceptions: which exception types, who converts them.
   - Docs: where decisions and module notes go.
3. **Open pass.** Find what else makes this code itself: base classes most code extends, traits used everywhere, naming schemes, custom helpers. Cap at about five findings.
4. **Present** all candidates in one batch: dimension, verdict, counts, two or three example paths, and the proposed one-line rule. Conflicts are presented as questions, not choices of future style.
5. **Record** only what the user approves, as short imperative lines ("Services return arrays; controllers wrap them with `json()`") in `.claude/rules/<name>.md` (frontmatter: `description`, and `paths:` globs unless it must load every session) or `.docs/`. No counts or file lists inside the rule.

## Output

Recorded rules (file and title), deferred conflicts, and notable "no signal" areas. Then continue the original task following the conventions found.

---

_Based on `infer-conventions` from Laravel Boost (MIT, https://github.com/laravel/boost), rewritten for this kit. Licence texts: Asas, `THIRD-PARTY-NOTICES.md`._
