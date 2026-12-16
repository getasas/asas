---
description: End every finished task with the ready-to-run ship command; the user runs it
---

# Ship message

- You commit your own work (`auto-commit`); the user pushes. When the branch is ready for review, close with the ready-to-run command, without being asked:
  `ship -Push`. Add `. ./gitship/ship.sh` first when the shell may not have it loaded (bash or zsh, at the project root). It pushes the branch normally (no force) and creates or updates the merge request.
- Do not give `ship -Message` for your own work: it is for changes the user made by hand. It commits tracked changes only and stops when untracked files exist.
- Never run `ship` (any flag) or `ship-client` yourself (`no-agent-push`), and never load `gitship/ship.sh` in your own shell.
- Client delivery (`ship-client`: only `backend/` reaches the client repository, with its whole history) and the first setup are described in `gitship/README.md`. Read it before any question about delivery.
- Quick fixes requested by the user count too.
- If nothing is committed and ready to push, say so instead of giving a command.
