# mcp-laravel-boost

Laravel Boost is Laravel's own MCP server for coding agents. It runs inside the app and gives the agent the database schema, read queries, the last error, log entries and a search of the Laravel documentation for the installed versions.

Official source (read 2026-12-13): https://laravel.com/docs/13.x/boost

## What this piece adds

| File | What |
|---|---|
| `.mcp.json` | The server `laravel-boost`: `php ${CLAUDE_PROJECT_DIR:-.}/backend/artisan boost:mcp` |
| `.claude/rules/mcp-laravel-boost.md` | When the agent uses it and what it must not do |

Laravel documents the command as `php artisan boost:mcp`. This kit keeps the app in `backend/` and `.mcp.json` at the project root, so the entry names `${CLAUDE_PROJECT_DIR:-.}/backend/artisan`: the project root when Claude Code sets `CLAUDE_PROJECT_DIR`, the start folder otherwise.

The entry sets `BOOST_RULES_ENABLED=false`. Laravel documents this variable: it removes Boost's `record-rule` tool and stops Boost from managing `.ai/rules`. The project's rules already live in `.claude/rules/`.

## What the developer does

The server needs a dev package in `backend/`. The kit does not install it. Run:

```
cd backend
composer require laravel/boost --dev
```

That is enough for the MCP server.

`php artisan boost:install` is optional. It writes Boost's own guideline block into `CLAUDE.md` or `AGENTS.md` inside `backend/`, its skills, and its own `.mcp.json` inside `backend/`. The project already has rules and a root `.mcp.json`, so skip it unless you want Boost's guidelines too. Laravel says these generated files may be added to `.gitignore`.

## Keys

None. The server reads the app's own local configuration.

## Not verified

- The entry was not started against a real project.
- The path starts with `${CLAUDE_PROJECT_DIR:-.}`, so it does not depend on the folder the server starts in when Claude Code sets that variable. That Claude Code sets it for a server of `.mcp.json` was not tried; without it the path falls back to the start folder.
- That `boost:mcp` works without running `boost:install` first is read from Laravel's "Manually Registering the MCP Server" section, not tried.

## Approve the server (each developer, once)

Claude Code does not use a server from the project's `.mcp.json` until the developer approves it.

1. Open `claude` in the project root. It asks about the servers of `.mcp.json`. Approve the ones you want.
2. `/mcp` inside Claude Code shows each server and its state. `claude mcp list` does the same from a shell.
3. `claude mcp reset-project-choices` forgets the answers, so Claude Code asks again.

A setting committed in the project cannot approve a server for you. In `claude -p` runs there is no question: the servers of `.mcp.json` load without one.

## Never commit

- A token, key or password in `.mcp.json`. The file is committed and holds `${NAME}` references only.
- A changed entry with your own key. Keep a personal entry in the local scope instead: `claude mcp add --scope local ...` stores it in `~/.claude.json`, outside the project, and it wins over the project entry of the same name.

Source for both sections: https://code.claude.com/docs/en/mcp (read 2026-12-13).

## Leave it out

Kind: `mcp`. It is in no workspace preset. A project gets it only when it is chosen: `--module <this piece>` or `modules` in a plan.
