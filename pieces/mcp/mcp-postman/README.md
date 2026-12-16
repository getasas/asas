# mcp-postman

Postman's remote MCP server. The agent reads the workspaces, collections and environments of the developer's Postman account.

Official sources (read 2026-12-13):

- https://learning.postman.com/docs/reference/postman-api/postman-mcp-server/postman-mcp-remote-server/
- https://github.com/postmanlabs/postman-mcp-server

## What this piece adds

| File | What |
|---|---|
| `.mcp.json` | The server `postman`: `https://mcp.postman.com/minimal` (HTTP) |
| `.claude/rules/mcp-postman.md` | When the agent uses it and what it must not do |

`/minimal` is Postman's smallest tool set. Postman also documents `/code` and `/mcp` (all tools, more than 100). The piece ships the smallest one.

## Keys

None in the project. Postman documents two ways to sign in, and this piece uses the first:

| Way | How |
|---|---|
| OAuth (used here) | Open `/mcp` in Claude Code, choose `postman`, sign in in the browser. Postman says Claude Code uses OAuth when no header is given |
| API key | A header `Authorization: Bearer <key>`. Needed for the EU server (`https://mcp.eu.postman.com/minimal`), which has no OAuth. Keep such an entry in your local scope, not in the project |

Who supplies the account: the developer (their own Postman account, invited to the team's workspace).

## Read-only by default

The server has no read-only switch that we could confirm. The rule tells the agent to read only, and to write only when the user asks.

## Not verified

- The connection was not tried.
- Which tools the minimal set holds, one by one. Postman's page does not list them.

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
