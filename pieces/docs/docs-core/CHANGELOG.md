# Changelog: docs-core

## 0.2.0 (2026-12-14)

- Owns `docs/ARCHITECTURE.md` and the Postman stand-in `docs/postman-collection.json`, moved from `backend/docs/` (lead, 2026-12-14): the project docs folder holds them, and they no longer reach the client repo.
- New project layout (lead, 2026-12-14): the folder is `.docs/` and is committed; only `.docs/private/` is git-ignored. The piece lists its own files one by one (`DEPLOYMENT.md` belongs to the deploy pieces, `QUEUE-WORKERS.md` to the queue pieces); `.docs/kit/kit.profile.json` is a core file no piece owns.

## 0.1.0 (2026-12-13)

- First version: the files this piece owns were already in every project; they are now a piece that can be left out.
