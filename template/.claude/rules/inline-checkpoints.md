---
description: When executing a plan inline, stop at a checkpoint after each task
---

# Inline checkpoints

When executing an implementation plan inline in this session:

1. Complete one plan task at a time.
2. Check that task (a targeted test or a quick manual check, per `tests-on-demand`).
3. Commit it locally.
4. Stop at a checkpoint: summarize what landed, what was and was not verified, and the delivery command if the branch is ready. Ask before the next task.
5. Do not batch several tasks without an explicit "continue" or "next" from the user.
