# deploy-docker

Run the API in containers: a production `Dockerfile`, a compose file with three services (the app, a queue worker, the scheduler) and a runbook.

**It was never run on a server.** The image was not built and the containers were not started. The first project that uses it must treat its first deploy as the test and correct the files.

Kind: `tool`. It replaces `deploy` (a script on a server that pulls from git): the two conflict, so choose it with `--module deploy-docker --without deploy` (or `modules` and `without` in a plan). It is in no workspace preset.

Leaving out `deploy` also leaves out `ai-deploy`, the agent's deploy rule and skill, which describe the script. This piece has no agent text of its own yet.

The containers run the queue themselves. Leave out the queue piece too when nothing else on the server runs workers: `--without deploy,queue-worker`.

Needs: `git-core`, `docs-core`.

## What it adds

| File | What |
|---|---|
| `backend/Dockerfile` | `php:8.4-apache`, the PHP extensions the app needs, the code, `composer install --no-dev`. No secret inside. |
| `backend/docker/php.ini` | Production PHP settings (opcache, upload size). |
| `backend/.dockerignore` | Keeps `.env`, `vendor`, tests and local files out of the build. |
| `backend/compose.production.yml` | `app` (port `APP_PORT`, default 8080, with a health check), `queue`, `scheduler`; one volume for uploaded files. |
| `.docs/DEPLOYMENT.md` | "First setup", normal deploy, checks, rollback, what must never be done. |

Everything is inside `backend/` because only `backend/` reaches the client repository, which is what the server clones.

## What it leaves to the project

- The database server (outside compose).
- HTTPS and the proxy in front.
- Redis, when the project needs it.
- A registry: the image is built on the server.

## Not verified

Everything. See the last section of its `.docs/DEPLOYMENT.md`.
