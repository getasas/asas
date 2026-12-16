# mcp-trello

Trello's official remote MCP server, hosted by Atlassian. The agent reads the boards, lists and cards of one workspace.

Official sources (read 2026-12-13):

- https://support.atlassian.com/trello/docs/connect-trello-to-ai-assistants-with-trello-mcp/
- https://github.com/atlassian/trello-mcp-server

## What this piece adds

| File | What |
|---|---|
| `.mcp.json` | The server `trello`: `https://mcp.trello.com/v1` (HTTP) |
| `.claude/rules/mcp-trello.md` | When the agent uses it and what it must not do |

## Keys

None in the project. Trello says its MCP server uses OAuth 2.0 and does not accept an API token. Open `/mcp` in Claude Code, choose `trello`, sign in in the browser, choose the workspace.

Who supplies the account: the developer, a member of the project's workspace.

One connection covers one workspace.

## Read-only by default

Trello's consent screen asks which permissions to grant: Read, Write, Search. **Grant Read and Search only.** That makes the server read-only for this developer. To allow writes later, disconnect and connect again with Write.

The rule also tells the agent to read only, and to change a card only when the user asks.

## Not verified

- The connection was not tried from Claude Code. Trello's page names Claude, Cursor and others, and says any app with MCP support works; it has no Claude Code steps.
- The value `"type": "http"` is read from the Cursor link in Atlassian's repository, not from a Claude Code example.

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
