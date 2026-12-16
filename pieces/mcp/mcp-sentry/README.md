# mcp-sentry

Sentry's remote MCP server. The agent reads the issues, events and traces of the product's errors.

Official source (read 2026-12-13): https://mcp.sentry.dev/ (Sentry's own page for the server; `https://docs.sentry.io/product/sentry-mcp/` redirects to it)

## What this piece adds

| File | What |
|---|---|
| `.mcp.json` | The server `sentry`: `https://mcp.sentry.dev/mcp` (HTTP) |
| `.claude/rules/mcp-sentry.md` | When the agent uses it and what it must not do |

## Keys

None in the project. Sentry says all connections use OAuth: open `/mcp` in Claude Code, choose `sentry`, sign in in the browser.

Who supplies the account: the client or the team lead gives the developer access to the Sentry organization.

## Limit it to one project

Sentry documents two narrower addresses:

- `https://mcp.sentry.dev/mcp/{organizationSlug}`: one organization.
- `https://mcp.sentry.dev/mcp/{organizationSlug}/{projectSlug}`: one project.

The piece ships the general address, because the kit does not know the slugs. Once they are known, change the `url` of `sentry` in `.mcp.json` to the project address and commit it. A slug is not a secret.

## Read-only by default

The server has no read-only switch that we could confirm. The rule tells the agent to read only, and to change an issue only when the user asks.

## Self-hosted Sentry

Sentry says a self-hosted Sentry needs `SENTRY_HOST` in the server's environment, with the local (stdio) server. That set-up is not part of this piece.

## Not verified

- The connection was not tried.
- Which of the server's tools write. Sentry's page lists "managing projects" among its uses but does not mark the tools.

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
