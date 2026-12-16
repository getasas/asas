---
name: deploying
description: "Deploy this Laravel API to a staging or production server: pre-deploy checks, gitship/deploy.sh, the production check, scheduler and queue workers, health check and rollback. Use when asked to deploy, release, set up a server, or when a deploy failed."
---

# Deploying

The runbook is `.docs/DEPLOYMENT.md`; the script is `gitship/deploy.sh`, copied to each server (it never reaches the client repository; copy it again when it changes). Read both before acting. This skill is the order of work, not a second copy of them.

## Who runs what

The user runs everything on a server and every push. You prepare, explain and read the output they paste. Never connect to a server, never ask for passwords, keys or `.env` values; if one is pasted, tell the user to rotate it.

## Before a deploy

1. The branch is the right one in the client repository (the staging branch `{{STAGING_BRANCH}}` or the production branch `{{PRODUCTION_BRANCH}}`; see `.docs/DEPLOYMENT.md`; the agency repo's `{{BASE_BRANCH}}` is not deployed) and the working tree is clean.
2. Full checks on the dev machine: the "Before delivery" part of `laravel-verification`.
3. List what this deploy changes: new migrations (is each one safe on real data? does it have a `down()`?), new `.env` keys (names only), new scheduled commands or queues, new seeders.
4. Settings: `php artisan check:production` on the server names every unsafe one. The script runs it itself; on the production branch (`{{PRODUCTION_BRANCH}}`) a failure stops the deploy before anything changes.

## The deploy

```
~/deploy.sh --dry-run   # first, read what would run (inside the app folder, or with APP_DIR set)
~/deploy.sh
```

It pulls fast-forward only and runs only what the changed files need. `--all` repeats every step after a failed run. Seeders are asked one by one; never run the root seeder on a server with real data.

## After

1. Health check: `GET {APP_URL}/api/v1/health` answers 200.
2. Workers restarted (`pm2 status` or `supervisorctl status`) and the cron line present; `php artisan schedule:list` shows the tasks.
3. Last lines of `storage/logs/laravel.log`.
4. Call one changed endpoint.

## When it fails

Read the first real error, not the last line. The marker is not updated on failure, so fixing the cause and running again repeats the missed steps. Fix code on the dev machine and commit; never edit on the server. Roll back by the "Rollback" section: no blind `migrate:rollback`, no force-push, no database restore without approval.

## Never

`cache:clear` (it holds token blacklist and OTP counters), `migrate:fresh`, `db:wipe`, `--ignore-platform-reqs`, `APP_DEBUG=true` on a public server.
