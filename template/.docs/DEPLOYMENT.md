# Deployment: {{PROJECT}}

Runbook for {{CLIENT}}'s Laravel API. Fill in the host facts once and keep this file current. Never write secrets here (no passwords, tokens, keys or `.env` values).

## Environments

| Environment | Branch | Where (fill in) | URL | Notes |
|---|---|---|---|---|
| Staging | `{{STAGING_BRANCH}}` | | | `APP_ENV=staging`, test data |
| Production | `{{PRODUCTION_BRANCH}}` (tags for releases) | | | `APP_ENV=production`, `APP_DEBUG=false` |

These are the branches of the **client repository** that the servers pull from. The agency repository works on `{{BASE_BRANCH}}` and feature branches and is never deployed. Set `DEPLOY_BRANCH` per server (default in the script is `{{PRODUCTION_BRANCH}}`; on staging use `DEPLOY_BRANCH={{STAGING_BRANCH}}`, for example in the shell profile). If a client uses other names, change them together in: this table, `DEPLOY_BRANCH` on each server, `gitship/deploy.sh` (default and the production check; then copy it to the servers again), and wherever else the project names its branches (its delivery settings and its CI file, when it has them).

## First-time server setup

1. **PHP 8.4** CLI and web, with extensions: `bcmath`, `ctype`, `curl`, `dom`, `exif`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pcntl` (queue), `pdo_mysql`, `tokenizer`, `xml`, `zip`. Check with `php -m`. Do not bypass missing extensions with `--ignore-platform-reqs`.
2. **Composer 2** available as `composer` (or set `COMPOSER=/path/to/composer`).
3. **Git deploy access**: a read-only deploy token (or deploy key) for the repository, used to clone over HTTPS or SSH. Store it in the server's credential helper or SSH config, never in the repo.
4. Clone the repository into the app folder (the folder that holds `artisan`). Check out the deploy branch.
5. Point the web root at `public/`.
6. Create the environment file: `cp .env.example .env`, then fill every key by hand (database, mail, SMS, storage, `APP_URL`, `APP_ENV`, `APP_DEBUG=false`). Restrict it: `chmod 600 .env`.
7. `composer install --no-dev --optimize-autoloader --no-interaction`
8. `php artisan key:generate` and `php artisan jwt:secret` (once per environment; changing them later logs everyone out).
9. `php artisan migrate --force`, then the seeders the project needs, by name: `php artisan db:seed --class=...`.
10. `php artisan permissions:sync`
11. `php artisan storage:link`
12. Permissions: the web and CLI user must write `storage/` and `bootstrap/cache/` (`chmod -R ug+rwX storage bootstrap/cache`, same owner or group).
13. Add the scheduler cron (below) and start the queue workers.
14. Copy the deploy script to the server once: it is `gitship/deploy.sh` in the project and is never in the client repository. For example `scp gitship/deploy.sh <user>@<server>:~/deploy.sh`, then `chmod +x ~/deploy.sh`. Inside the app folder run `~/deploy.sh --dry-run`, then `~/deploy.sh` (or set `APP_DIR=/path/to/app` to run it from anywhere). Copy it again whenever `gitship/deploy.sh` changes.
15. Check `/api/v1/health` (below).

## Normal deploy

On the server, inside the app folder (or with `APP_DIR` set):

```
~/deploy.sh             # normal
~/deploy.sh --dry-run   # show what would run, change nothing
~/deploy.sh --all       # run every step (first run or after a failed run)
```

It refuses to run with uncommitted local changes or on the wrong branch, backs up `.env` (copies kept next to the marker file), pulls the deploy branch (fast-forward only), then runs only what the changed files need:

| Changed | Step |
|---|---|
| `composer.json` / `composer.lock` | `composer install --no-dev --optimize-autoloader` |
| `.env.example` keys missing in `.env` | Warning with key names only; asks to continue |
| migrations | `php artisan migrate --force` |
| seeders | Lists them and asks `y/N`; only the changed ones; never on `--all` |
| routes | `php artisan permissions:sync` |
| every deploy | `optimize:clear`, `queue:restart`, a worker reload when the server has a process manager set up for the app, health check |

The marker file (default `~/.deploy/{{PROJECT}}/last-deploy`, override with `MARKER=`) holds the last fully deployed commit and is written only after every step, including the health check, succeeded. If a run fails, fix the cause and run again: the failed steps repeat.

Settings at the top of the script can be overridden from the environment: `DEPLOY_BRANCH`, `MARKER`, `PHP`, `COMPOSER`.

## Production check

```
php artisan check:production
```

Fails when `APP_ENV` is not `production`, debug is on, the app name or keys are missing or default, SMS or mail only write to the log, `VERIFICATION_FIXED_CODE` is set, CORS allows every origin with credentials, or an installed module reports a problem (payments: stub or untested driver). Each line names the `.env` key. Warnings (no login limit, no audit trail, open CORS, sync queue) do not fail. The deploy runs it before pulling (on a first deploy, before migrating): on `{{PRODUCTION_BRANCH}}` a failure stops the deploy, on other branches it is only shown.

## Request limits and headers

Every `/api` response carries `nosniff`, `X-Frame-Options: DENY`, a referrer policy and a `default-src 'none'` content policy. HSTS is off until `SECURITY_HSTS_MAX_AGE` is set. A body over 2048 KB gets 413 (file uploads excepted: their own rules and `post_max_size` bound them). Nesting over 8, a list over 1000 items or more than 5000 values gets 422. Change them with the `INPUT_*` keys. Tell the mobile and web teams these limits.

## Scheduler

One cron line, every minute (use the full PHP path and the app folder of this server):

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

The tasks are listed in `bootstrap/app.php` (`withSchedule`). See what is scheduled and when it runs next:

```
php artisan schedule:list
```

| Command | When | What |
|---|---|---|
| `users:purge-deleted` | daily | Hard-deletes accounts soft-deleted more than `ACCOUNT_PURGE_AFTER_DAYS` days ago (default 30) |
| `sms:prune` | daily | Deletes SMS delivery log rows older than `SMS_DELIVERIES_PRUNE_AFTER_DAYS` days (default 90) |
| `media:clean-orphaned` | every 2 minutes | Removes temporary uploads that were never attached |
| `devices:prune` | daily | Devices module only: deletes push tokens not refreshed for `DEVICES_PRUNE_AFTER_DAYS` days (default 90) |
| `audit:prune` | daily | Audit module only: deletes audit logs older than `AUDIT_RETENTION_DAYS` days |

Every task runs on one server only and never overlaps itself, which needs a shared cache (`CACHE_STORE=database` or `redis`, not `file` on several servers). A failed run writes a `Scheduled task failed` line to the log. A task of a module that is not installed is skipped. To add a task, add the command and its frequency to the `$tasks` list.

## SMS (verification codes)

`SMS_DRIVER=log` writes codes to the log (local only). In production the app refuses `log`, an empty value and unknown names, so phone codes fail loudly instead of silently going nowhere. Set `SMS_DRIVER` to a provider listed in `config/sms.php` and its keys in `.env` (adding a provider takes one 30-line class, see the comments in `config/sms.php`). Each send is recorded in the `sms_deliveries` table (masked phone, driver, status, error; never the message). `VERIFICATION_FIXED_CODE` is ignored in production; do not set it there.

## Queue workers

Workers run the code that was loaded when they started, so `queue:restart` (done by every deploy) makes them exit after the current job; whatever supervises them must start them again on the new code.

## Health check

`GET {APP_URL}/api/v1/health` must answer 200. The deploy script calls it when `APP_URL` is set in `.env`. Check it by hand after any server change:

```
curl -fsS https://your-domain/api/v1/health
```

Also look at the last lines of `storage/logs/laravel.log` and confirm the workers are alive (`pm2 status` or `supervisorctl status`).

## Rollback

1. Note the last good commit (the marker file shows the last fully deployed one).
2. `git checkout <good-commit>` (or `git reset --hard <good-commit>` after saving anything needed), then `composer install --no-dev --optimize-autoloader --no-interaction`.
3. Migrations: do not run `migrate:rollback` blindly. If the bad deploy added a migration, check its `down()` and whether data was written; prefer a forward fix migration. Restore the database from backup only as a last resort and only with the team lead's approval.
4. `php artisan optimize:clear`, `php artisan queue:restart`, reload pm2 or supervisor, check the health endpoint.
5. Put the marker back on the good commit (`git rev-parse HEAD > ~/.deploy/{{PROJECT}}/last-deploy`) and tell the team. The deploy branch on the remote still has the bad commit: fix it with a revert commit there, not by force-push.
6. If `.env` was damaged, restore the newest copy from the `env-backups` folder next to the marker file.

## Never

- Never run `cache:clear` casually: the cache can hold the JWT blacklist, OTP counters and idempotency keys. `optimize:clear` is the safe one.
- Never run all seeders (`db:seed` with no `--class`, or the root seeder) on a server that has real data.
- Never store secrets in the repository, this file, commits or chat. `.env` lives only on the server (and backups with mode 600).
- Never edit code directly on the server: the deploy refuses a dirty tree, and the fix belongs in a commit.
- Never use `--ignore-platform-reqs` or `migrate:fresh` / `db:wipe` outside local development.
- Never leave `APP_DEBUG=true` on a public server.

## First setup

Fill in the environments table (host, URL), the PHP version of the server and the scheduler entries as soon as they are known.
