# mcp-database

Read-only SQL on the developer's local MySQL, for the agent. The server is DBHub (`@bytebase/dbhub`, by Bytebase), started on the machine with `npx`. Nothing is hosted.

Official sources (read 2026-12-13):

- https://dbhub.ai/config/command-line (the command, `--transport`, `--config`, the MySQL address form)
- https://dbhub.ai/config/toml (`readonly`, `max_rows`, `${NAME}` in the file)
- https://code.claude.com/docs/en/mcp (Claude Code's documentation uses DBHub as its database example)

## What this piece adds

| File | What |
|---|---|
| `.mcp.json` | The server `dbhub`: `npx -y @bytebase/dbhub@latest --transport stdio --config ${CLAUDE_PROJECT_DIR:-.}/.mcp/dbhub.toml` |
| `.mcp/dbhub.toml` | One source on `127.0.0.1:3306`, and the SQL tool with `readonly = true` and `max_rows = 200` |
| `.claude/rules/mcp-database.md` | When the agent uses it and what it must not do |

DBHub documents that read-only can be set only in a configuration file, not by a flag. That is why the piece carries the file.

## Keys

| Name | What | Who supplies it |
|---|---|---|
| `LOCAL_DB_USER` | A MySQL user of the local database | The developer |
| `LOCAL_DB_PASSWORD` | Its password | The developer |
| `LOCAL_DB_NAME` | The local database name | The developer |

These are the kit's own names. The entry passes them to DBHub, and `.mcp/dbhub.toml` builds the address from them.

Use a user that can only read. In MySQL, as an administrator:

```sql
CREATE USER 'agent_reader'@'localhost' IDENTIFIED BY '<a password>';
GRANT SELECT, SHOW VIEW ON `<database>`.* TO 'agent_reader'@'localhost';
```

Then set the three variables on the machine, never in a file of the project:

- Windows: `setx LOCAL_DB_USER "agent_reader"` (the same for the other two), then open a new terminal.
- macOS and Linux: `export LOCAL_DB_USER="agent_reader"` (the same for the other two) in your shell profile.

A password with characters such as `@`, `:` or `/` must be URL-encoded, because it becomes part of an address.

With a variable missing the project still opens. The entry gives each of the three an empty default, so the missing one reaches DBHub empty and the server does not connect to the database.

## Local only, read-only

- The host `127.0.0.1` and the port `3306` are written in `.mcp/dbhub.toml`. Change the port there if your local MySQL uses another one. Do not change the host.
- Two guards keep it read-only: DBHub's `readonly = true`, and a database user with `SELECT` only. Use both.

## Not verified

- The server was not started and no query was run.
- The path starts with `${CLAUDE_PROJECT_DIR:-.}`, so it does not depend on the folder the server starts in when Claude Code sets that variable. That Claude Code sets it for a server of `.mcp.json` was not tried; without it the path falls back to the start folder.
- The three variables have an empty default (`${LOCAL_DB_USER:-}`), so a variable that is not set arrives empty and not as the literal text `${LOCAL_DB_USER}`. This was not tried with a real start.
- `npx` on Windows was not tried for this server.
- The exact statements DBHub's read-only mode lets through for MySQL (its own "Read-Only Mode" page was not read).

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
