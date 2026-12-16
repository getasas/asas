---
description: Commit every finished change locally and automatically; never push without approval
---

# Auto-commit every change

- **When:** as soon as a piece of work is finished, commit it locally. Do not ask first and do not batch several pieces into one commit.
- **What:** one commit per finished piece, staged by explicit paths (`git add <files>`; never `-A`, `.`, `--all` or `-u`). If the working tree mixes pieces, split it into separate commits. Unfinished or failing work is not committed. Never `--amend` or `--no-verify`.
- **Message:** `type(scope): summary` with `feat`, `fix`, `docs`, `chore`, `test`, `refactor`. No AI mention anywhere (no `Co-Authored-By`, no "Generated with").
- **Tests** follow `tests-on-demand`. Never commit secrets (`.env`, credentials).
- **Never push** or touch a remote (`no-agent-push`). Auto-commit is local only; the user ships.
