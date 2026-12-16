# ai-hooks

Two Claude Code hooks: one blocks edits to a migration git already tracks once the project has a tag, one runs Pint on the PHP file the agent just changed. They need a real php executable on PATH.

Kind: `ai`. Leave it out with `--without ai-hooks` (or `without` in a plan).

Needs: `ai-laravel`.
