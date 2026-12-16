# Deployment: {{PROJECT}}

Runbook for {{CLIENT}}'s Laravel API, run in containers. Fill in the host facts once and keep this file current. Never write secrets here (no passwords, tokens, keys or `.env` values).

**This setup was never run on a server.** Treat the first deploy as its test: go step by step and correct this file with what you find.

## What runs

One image, built from `backend/Dockerfile` (in the client repository: `Dockerfile` at the root), runs three containers. They are defined in `compose.production.yml`:

| Service | What |
|---|---|
| `app` | Apache and PHP 8.4, serving `public/` on port 80 of the container (port `APP_PORT` of the host, default 8080) |
| `queue` | `php artisan queue:work` for the default queue |
| `scheduler` | `php artisan schedule:work` (runs the scheduled tasks every minute; no cron line is needed) |

Not in the file, on purpose:

- **The database.** `DB_HOST` names a MySQL server that is run and backed up elsewhere.
- **HTTPS.** A proxy in front of `app` ends HTTPS and passes requests to `APP_PORT`.
- **Redis.** Add it only when the project uses it for cache or queues.

Uploaded files are in the volume `storage` (`storage/app` in the containers). Back it up. Logs go to the container output (`LOG_CHANNEL=stderr`).

## Environments

| Environment | Branch | Where (fill in) | URL | Notes |
|---|---|---|---|---|
| Staging | `{{STAGING_BRANCH}}` | | | `APP_ENV=staging`, test data |
| Production | `{{PRODUCTION_BRANCH}}` (tags for releases) | | | `APP_ENV=production`, `APP_DEBUG=false` |

These are the branches of the **client repository** that the servers pull from. The agency repository works on `{{BASE_BRANCH}}` and feature branches and is never deployed.

## First setup

On the server, once:

1. Install Docker Engine with the compose plugin. Check: `docker compose version`.
2. Git access: a read-only deploy token or deploy key for the client repository. Store it in the server's credential helper or SSH config, never in the repository.
3. Clone the repository and check out the deploy branch. The folder holds `artisan`, `Dockerfile` and `compose.production.yml`.
4. Create the environment file: `cp .env.example .env`, then fill every key by hand (database, mail, SMS, storage, `APP_URL`, `APP_ENV`, `APP_DEBUG=false`). Set `QUEUE_CONNECTION=database` (or `redis`), not `sync`. Restrict the file: `chmod 600 .env`.
5. Keys, once per environment (changing them later logs everyone out). Print them and paste them into `.env` by hand as `APP_KEY` and `JWT_SECRET`:
   ```
   docker compose -f compose.production.yml build
   docker compose -f compose.production.yml run --rm app php artisan key:generate --show
   docker compose -f compose.production.yml run --rm app php artisan jwt:secret --show
   ```
6. Database: `docker compose -f compose.production.yml run --rm app php artisan migrate --force`, then the seeders the project needs, by name: `... run --rm app php artisan db:seed --class=...`.
7. Permissions: `docker compose -f compose.production.yml run --rm app php artisan permissions:sync`
8. Check the settings: `docker compose -f compose.production.yml run --rm app php artisan check:production`. Fix every line it prints before going on.
9. Start: `docker compose -f compose.production.yml up -d`
10. Public files: `docker compose -f compose.production.yml exec app php artisan storage:link`. The link is inside the container, so run it again after each deploy.
11. Point the proxy at `APP_PORT` and check the health endpoint (below).

Fill in the environments table (host, URL) as soon as the facts are known.

## Normal deploy

On the server, inside the app folder:

```
git pull --ff-only
docker compose -f compose.production.yml build
docker compose -f compose.production.yml run --rm app php artisan check:production
docker compose -f compose.production.yml run --rm app php artisan migrate --force
docker compose -f compose.production.yml up -d
docker compose -f compose.production.yml exec app php artisan storage:link
```

Then:

- When the routes changed: `docker compose -f compose.production.yml exec app php artisan permissions:sync`
- When `.env.example` has a new key: add it to `.env` first. A container reads `.env` only when it is created, so `up -d` after a change to `.env`.
- Check the health endpoint and `docker compose -f compose.production.yml ps`: the three services are `running` and `app` is `healthy`.

`up -d` replaces the three containers with the new image. The queue container gets 60 seconds to finish its job; raise `stop_grace_period` when jobs are longer.

There is no config cache step: the settings come from the environment at start, and a cache built in the image would freeze build-time values.

## Production check

```
docker compose -f compose.production.yml run --rm app php artisan check:production
```

It fails when `APP_ENV` is not `production`, debug is on, the app name or keys are missing or default, SMS or mail only write to the log, `VERIFICATION_FIXED_CODE` is set, CORS allows every origin with credentials, or an installed module reports a problem. Each line names the `.env` key. Warnings do not fail. Nothing runs it for you here: run it before every production deploy and stop when it fails.

## Queue and scheduler

- Queue: `docker compose -f compose.production.yml logs -f queue` shows the worker. Failed jobs: `... exec app php artisan queue:failed`, then `... exec app php artisan queue:retry <id>`.
- A second queue (for example `notifications`): copy the `queue` service in `compose.production.yml`, name it `queue-notifications` and add `--queue=notifications` to its command.
- Scheduler: `docker compose -f compose.production.yml exec app php artisan schedule:list` shows the tasks and when each runs next. Run one scheduler container only.

## Health check

`GET {APP_URL}/api/v1/health` must answer 200. The `app` container checks it itself every 30 seconds. By hand:

```
curl -fsS https://your-domain/api/v1/health
docker compose -f compose.production.yml ps
docker compose -f compose.production.yml logs --tail=100 app
```

## Rollback

1. Note the last good commit: `git log --oneline -5`.
2. `git checkout <good-commit>`, then build and `up -d` as in a normal deploy.
3. Migrations: do not run `migrate:rollback` blindly. If the bad deploy added a migration, check its `down()` and whether data was written; prefer a forward fix migration. Restore the database from backup only as a last resort and only with the team lead's approval.
4. Check the health endpoint and tell the team. The deploy branch on the remote still has the bad commit: fix it with a revert commit there, not by force-push. Then `git checkout` the deploy branch again.

To make rollbacks faster, tag each image: build with `APP_TAG=<commit>` in the shell and start the old tag again with the same variable.

## Never

- Never put `.env` in the image or in git. `backend/.dockerignore` keeps it out of the build; do not remove that line.
- Never run `docker compose down -v`: `-v` deletes the volume with the uploaded files.
- Never run all seeders (`db:seed` with no `--class`, or the root seeder) on a server that has real data.
- Never run `cache:clear` casually: the cache can hold the JWT blacklist, OTP counters and idempotency keys. `optimize:clear` is the safe one.
- Never edit code inside a running container: the next deploy loses it, and the fix belongs in a commit.
- Never use `migrate:fresh` or `db:wipe` outside local development.
- Never leave `APP_DEBUG=true` on a public server.

## Not verified

Nothing in this file was run: not the build of the image, not the three containers, not the health check, not a rollback. Unknown until the first server: how the app sees the client address and HTTPS behind the proxy (trusted proxies), and whether the file cache and the database cache are enough for one server.
