# mcp-figma

Figma's remote MCP server. The agent reads the design the user links, so the API it writes matches the screens.

Official source (read 2026-12-13): https://developers.figma.com/docs/figma-mcp-server/remote-server-installation/

## What this piece adds

| File | What |
|---|---|
| `.mcp.json` | The server `figma`: `https://mcp.figma.com/mcp` (HTTP) |
| `.claude/rules/mcp-figma.md` | When the agent uses it and what it must not do |

Figma's page gives the Claude Code command `claude mcp add --transport http figma https://mcp.figma.com/mcp`. The entry of this piece is the same server at project scope. Figma also offers a Claude Code plugin, which this piece does not use.

## Keys

None in the project. Figma says: you sign in with your Figma account the first time you connect. Open `/mcp` in Claude Code, choose `figma`, sign in in the browser.

Who supplies the account: the developer, invited by the client or the designer to the design files.

## Read-only by default

The server has no read-only switch that we could confirm. The rule tells the agent to read only, and to write to a file only when the user asks.

## Not verified

- The connection was not tried.
- What a Figma seat or plan allows through this server.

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
