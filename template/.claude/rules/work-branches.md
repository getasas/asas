---
description: Work on feat/fix/task branches cut from {{BASE_BRANCH}}; {{BASE_BRANCH}} only receives finished work
---

# Work branches

- One branch per task, cut from the latest `{{BASE_BRANCH}}`: `feat/<slug>`, `fix/<slug>`, `task/<slug>` (kebab-case). Slices of one feature are commit groups on its branch. Never commit task work on `{{BASE_BRANCH}}`.
- Leave unrelated uncommitted changes untouched and unstaged.
- If `{{BASE_BRANCH}}` moves, merge it into the branch. No rebase of shared history, no force.
- The user pushes the branch and merges it. Merge locally only when the user asks; on a conflict, stop and report.
- After a merge the user confirmed, delete the branch with `git branch -d` (never `-D`, never remote branches).
