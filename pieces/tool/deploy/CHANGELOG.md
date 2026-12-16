# Changelog: deploy

## 0.2.0 (2026-12-14)

- The script moves from `backend/deploy/deploy.sh` to `gitship/deploy.sh` (lead, 2026-12-14), so it no longer reaches the client repo. It is copied to the server once; it works on `APP_DIR`, else the folder it runs from, else `../backend` beside it.
- The runbook is `.docs/DEPLOYMENT.md` (new project layout, lead 2026-12-14).

## 0.1.0 (2026-12-13)

- First version: the files this piece owns were already in every project; they are now a piece that can be left out.
