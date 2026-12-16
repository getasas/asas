---
description: Decisions Claude would take alone go through the llm-council skill; the verdict is reported before acting
---

# Decide with the council

- **Trigger:** whenever Claude is about to choose between options on its own (design, schema, structure, naming, folder placement, library, API contract, behaviour change, scope of a fix, order of work, how to resolve a conflict between sources), run the `llm-council` skill (`.claude/skills/llm-council/SKILL.md`).
- **Frame it with the purpose:** every council question starts with the project's purpose and current state (`CLAUDE.md`, `.docs/current-status.md`, earlier records in `.docs/decisions/`), so the advisors know what we do and why.
- **Act on the verdict:** tell the user the verdict in a short summary, then follow the recommendation. Save a short record in `.docs/decisions/NNNN-slug.md` (from `0000-template.md`; committed, the one home for decisions).
- **Not councilled:** mechanical steps with one obvious answer, decisions the user already made, and business decisions only the user can make (pricing, policy, client rules). Those go to the user, with the council's recommendation attached.
- **User decisions win:** a decision the user has already made is never re-opened.
