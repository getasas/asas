---
description: Generic staging deploy pointer; read before any deploy, release or staging question
paths:
  - "gitship/deploy.sh"
  - ".docs/DEPLOYMENT.md"
---

# Staging deploy

- The deploy procedure is `.docs/DEPLOYMENT.md`; the server script is `gitship/deploy.sh` (not in the client repository: it is copied to each server, and copied again when it changes). Read both before any deploy question. Server facts (host, account, paths, branch) live there, not here.
- Release flow: commit on a branch, the user pushes the branch and merges it, then the user runs the deploy script on the server.
- The agent never pushes or deploys. Give the user the commands and, when useful, the checks below.
- Migrations on a shared environment are additive; a release runs `php artisan migrate --force` only. Never request `migrate:fresh` as part of a release.
- Health checks: use the health endpoint listed in `.docs/DEPLOYMENT.md`.
- A new `.env` key goes in `backend/.env.example` in the same commit; real values and secrets are set by hand on the server.
- A new deploy need (queue worker, scheduler entry, build step) updates `deploy.sh` and `.docs/DEPLOYMENT.md` in the same change.
- Never print staging credentials or commit them.
- On a shared hosting account, touch only this project's folders and processes.
