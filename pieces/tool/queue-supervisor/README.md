# queue-supervisor

Queue worker definitions for supervisor: `backend/supervisor/queue-worker.conf` (two programs: the default queue and the `notifications` queue) and its guide `.docs/QUEUE-WORKERS.md`.

Kind: `tool`. It replaces `queue-worker` (pm2): the two conflict, so choose it with `--module queue-supervisor --without queue-worker` (or `modules` and `without` in a plan). It is in no workspace preset.

Needs: `docs-core`.

## What it adds

| File | What |
|---|---|
| `backend/supervisor/queue-worker.conf` | The supervisor programs. The app folder, the user and the PHP path are set by hand on the server (the file says where). |
| `.docs/QUEUE-WORKERS.md` | First setup, daily commands, what a deploy must do. |

The config is inside `backend/` because only `backend/` reaches the client repository, and the server needs the file.

## Not verified

It was never run on a server.
