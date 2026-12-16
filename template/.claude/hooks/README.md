# Hooks

## guard-migrations.php (Claude Code, PreToolUse on Edit, Write, MultiEdit)

Blocks changes to a migration in `backend/database/migrations/` or `backend/modules/<module>/database/migrations/` that git already tracks, but only after the repository has its first tag. Before any tag everything is allowed. The agent is told to create a new migration instead. Bash deletes are not covered. If git fails, the edit is allowed.

Disable: remove its entry from `hooks.PreToolUse` in `.claude/settings.json`.

## format-php.php (Claude Code, PostToolUse on Edit, Write, MultiEdit)

Runs Pint on the PHP file the agent just changed under `backend/` (not `vendor/`, `storage/` or `bootstrap/cache/`). Never blocks; does nothing without Pint. The file can change right after an edit, so the agent reads it again before the next edit.

Disable: remove `hooks.PostToolUse` from `.claude/settings.json`.

## How they run, and when they do not

Both hooks use the exec form in `.claude/settings.json` (`"command": "php"`, `"args": ["${CLAUDE_PROJECT_DIR}/.claude/hooks/<hook>.php"]`): Claude Code starts `php` directly, with no shell, so the same entry works on Windows, macOS and Linux ([hooks docs](https://code.claude.com/docs/en/hooks)).

- `php` must be a real executable on PATH. Check: `where.exe php` on Windows (a `php.exe` must be listed; Herd adds `...\herd\bin\php84\php.exe`), `command -v php` elsewhere. A machine with only a `php.bat` shim cannot start it.
- When `php` cannot start, the hooks fail open: edits go through, the migration guard does not guard and nothing is formatted. This is on purpose (a missing PHP must not block all work). Check it on day one ("First setup" below).

## First setup

Run `where.exe php` (Windows) or `command -v php`. If no real `php` executable is listed (only a `php.bat`), tell the user plainly: the migration guard and the PHP formatter are off on this machine until a `php.exe` is on PATH.
