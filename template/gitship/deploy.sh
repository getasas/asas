#!/usr/bin/env bash
# {{PROJECT}} server deploy. Runs only the steps the changed files need.
# Usage: deploy.sh            normal deploy
#        deploy.sh --all      run every step, ignore what changed
#        deploy.sh --dry-run  show what would run; change nothing
# The script lives in gitship/ of the project, which never reaches the client repo: copy it to the server once.
# It works on the app folder (the folder that holds artisan and .git): APP_DIR when set, else the folder you run it
# from, else ../backend beside the script.

# ---------- Settings (override from the environment if needed) ----------
PROJECT_NAME="{{PROJECT}}"
DEPLOY_BRANCH="${DEPLOY_BRANCH:-{{PRODUCTION_BRANCH}}}"   # {{STAGING_BRANCH}} on staging, {{PRODUCTION_BRANCH}} on production
MARKER="${MARKER:-$HOME/.deploy/$PROJECT_NAME/last-deploy}"    # last commit that deployed fully
PHP="${PHP:-php}"                                              # must be PHP 8.4
COMPOSER="${COMPOSER:-composer}"
HEALTH_PATH="/api/v1/health"

set -euo pipefail
export GIT_PAGER=cat
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
if [ -n "${APP_DIR:-}" ]; then cd "$APP_DIR"
elif [ -f artisan ]; then :
elif [ -f "$SCRIPT_DIR/../backend/artisan" ]; then cd "$SCRIPT_DIR/../backend"
fi

ALL=0; DRY=0
for arg in "$@"; do
  case "$arg" in
    --all) ALL=1 ;;
    --dry-run) DRY=1 ;;
    *) echo "Unknown option: $arg (use --all or --dry-run)"; exit 2 ;;
  esac
done

step() { echo; echo "==> $*"; }
run() { if [ "$DRY" = 1 ]; then echo "[dry-run] $*"; else "$@"; fi; }
ask() {  # ask "question": yes only on an explicit y; no answer without a terminal
  [ -t 0 ] || { echo "$1 [y/N] (no terminal, assuming N)"; return 1; }
  local a; read -rp "$1 [y/N] " a; [ "$a" = y ]
}
changed() { [ "$ALL" = 1 ] || git diff --name-only "$FROM" "$TARGET" -- "$@" | grep -q .; }
CHECKED=0
prod_check() {  # unsafe settings stop a {{PRODUCTION_BRANCH}} (production) deploy; other branches only see them
  [ -f vendor/autoload.php ] && [ -f .env ] && $PHP artisan help check:production >/dev/null 2>&1 || return 0
  CHECKED=1
  step "check:production"
  if [ "$DRY" = 1 ]; then echo "[dry-run] would check the settings"; return 0; fi
  if $PHP artisan check:production; then return 0; fi
  if [ "$DEPLOY_BRANCH" = "{{PRODUCTION_BRANCH}}" ]; then echo "Stopped: fix the settings in .env, then run again."; exit 1; fi
  echo "Continuing: these only stop a deploy of {{PRODUCTION_BRANCH}}."
}

[ -f artisan ] || { echo "artisan not found: run this from the app folder, or set APP_DIR."; exit 1; }
[ -d .git ] || { echo "Not a git checkout."; exit 1; }

# ---------- Safety checks ----------
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
  echo "Refusing to deploy: the working tree has uncommitted local changes:"
  git status --short --untracked-files=no
  echo "Undo or commit them (on the dev machine), then run again."
  exit 1
fi
CURRENT=$(git rev-parse --abbrev-ref HEAD)
[ "$CURRENT" = "$DEPLOY_BRANCH" ] || { echo "Refusing: checked out '$CURRENT', deploy branch is '$DEPLOY_BRANCH'."; exit 1; }

# Before anything changes, with the code that is already there.
prod_check

# ---------- 1. Pull ----------
step "git pull ($DEPLOY_BRANCH)"
if [ "$DRY" = 1 ]; then
  git fetch origin "$DEPLOY_BRANCH" --quiet
  TARGET=FETCH_HEAD
  echo "[dry-run] would fast-forward to $(git rev-parse --short FETCH_HEAD)"
else
  git pull --ff-only origin "$DEPLOY_BRANCH"
  TARGET=HEAD
fi
TARGET_SHA=$(git rev-parse "$TARGET")

FROM=$(cat "$MARKER" 2>/dev/null || true)
if [ -z "$FROM" ] || ! git cat-file -e "${FROM}^{commit}" 2>/dev/null; then
  ALL=1; echo "Running every step (first run or last deploy commit not found)."
elif [ "$FROM" = "$TARGET_SHA" ] && [ "$ALL" = 0 ]; then
  echo "Nothing new since the last deploy ($(git log -1 --format='%h %s' "$TARGET"))."
  exit 0
else
  echo "Changes since last deploy:"; git log --oneline "$FROM".."$TARGET"
fi

# ---------- 2. Back up .env (never edited by this script) ----------
if [ -f .env ]; then
  BACKUP_DIR="$(dirname "$MARKER")/env-backups"
  step "back up .env"
  if [ "$DRY" = 1 ]; then echo "[dry-run] would copy .env to $BACKUP_DIR"
  else mkdir -p "$BACKUP_DIR"; cp -p .env "$BACKUP_DIR/.env.$(date +%Y%m%d-%H%M%S)"; chmod 600 "$BACKUP_DIR"/.env.* 2>/dev/null || true; fi
fi

# ---------- 3. Composer ----------
if changed composer.json composer.lock; then
  step "composer install"
  run $COMPOSER install --no-dev --optimize-autoloader --no-interaction
else echo "-- composer: no change, skipped"; fi

# First deploy: the check could not run before the pull, so run it before any migration.
[ "$CHECKED" = 1 ] || prod_check

# ---------- 4. Missing .env keys (names only, never values) ----------
if [ -f .env ] && [ -f .env.example ]; then
  MISSING=$(comm -23 <(grep -oE '^[A-Z][A-Z0-9_]*=' .env.example | sort -u) \
                     <(grep -oE '^[A-Z][A-Z0-9_]*=' .env | sort -u) | tr -d '=' || true)
  if [ -n "$MISSING" ]; then
    step "WARNING: keys in .env.example that are missing from .env:"
    echo "$MISSING"
    [ "$DRY" = 1 ] || ask "Add them to .env first. Continue anyway?" || { echo "Stopped. Edit .env and run again."; exit 1; }
  fi
fi

# ---------- 5. Migrations ----------
if changed ':(glob)**/database/migrations/**'; then
  step "migrate"; run $PHP artisan migrate --force
else echo "-- migrate: no new migrations, skipped"; fi

# ---------- 6. Seeders (only changed ones, only after confirmation, never all) ----------
SEEDERS=""
if [ "$ALL" = 0 ]; then
  SEEDERS=$(git diff --name-only --diff-filter=AM "$FROM" "$TARGET" -- ':(glob)**/database/seeders/**' \
            | grep '\.php$' | grep -v 'DatabaseSeeder\.php' || true)
fi
if [ -n "$SEEDERS" ]; then
  step "Seeders changed:"; echo "$SEEDERS"
  if [ "$DRY" = 1 ]; then echo "[dry-run] would ask before running them"
  elif ask "Run these seeders?"; then
    for f in $SEEDERS; do
      class="Database\Seeders\$(echo "${f#database/seeders/}" | sed 's/\.php$//; s#/#\#g')"
      echo "-- seeding $class"; $PHP artisan db:seed --class="$class" --force
    done
  fi
else echo "-- seeders: none changed (seeders never run on --all)"; fi

# ---------- 7. Caches and queue (never cache:clear: it holds JWT blacklist, OTP counters, idempotency keys) ----------
step "optimize:clear"; run $PHP artisan optimize:clear
step "queue:restart";  run $PHP artisan queue:restart

# ---------- 8. Permissions when routes changed ----------
if ! $PHP artisan help permissions:sync >/dev/null 2>&1; then echo "-- permissions:sync: command not installed (no admin module), skipped"
elif changed ':(glob)**/routes/**'; then
  step "permissions:sync"; run $PHP artisan permissions:sync
else echo "-- permissions:sync: routes unchanged, skipped"; fi

# ---------- 9. pm2 queue workers ----------
if command -v pm2 >/dev/null 2>&1 && [ -f ecosystem.yml ]; then
  step "pm2 reload"; run pm2 reload ecosystem.yml
else echo "-- pm2: not installed or no ecosystem.yml, skipped"; fi

# ---------- 10. Health check ----------
APP_URL=$(grep -E '^APP_URL=' .env 2>/dev/null | head -n1 | cut -d= -f2- | tr -d "\"'\r" || true)
if [ -n "$APP_URL" ] && command -v curl >/dev/null 2>&1; then
  step "health check ${APP_URL%/}$HEALTH_PATH"
  if [ "$DRY" = 1 ]; then echo "[dry-run] would call it"
  else curl -fsS --max-time 20 "${APP_URL%/}$HEALTH_PATH" >/dev/null && echo "healthy" \
       || { echo "HEALTH CHECK FAILED: marker not updated. See .docs/DEPLOYMENT.md (rollback)."; exit 1; }
  fi
else echo "-- health check: APP_URL or curl missing, skipped"; fi

# ---------- Done: write the marker only after a fully successful run ----------
if [ "$DRY" = 1 ]; then step "Dry run finished: nothing changed, marker untouched."
else
  mkdir -p "$(dirname "$MARKER")"; git rev-parse HEAD > "$MARKER"
  step "Deployed: $(git log -1 --format='%h %s')"
fi
