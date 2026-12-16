# mcp-gitlab

GitLab's own MCP server, with its read-only header. The agent reads projects, merge requests, work items, repository files and pipelines.

Official sources (read 2026-12-13):

- https://docs.gitlab.com/user/gitlab_duo/model_context_protocol/mcp_server/
- https://docs.gitlab.com/user/model_context_protocol/mcp_server_tools/ (the tools)

## What this piece adds

| File | What |
|---|---|
| `.mcp.json` | The server `gitlab`: `https://${GITLAB_HOST:-gitlab.com}/api/v4/mcp` (HTTP), header `X-Gitlab-Mcp-Server-Read-Only: true` |
| `.claude/rules/mcp-gitlab.md` | When the agent uses it and what it must not do |

## Keys

None in the project. GitLab's server uses OAuth: open `/mcp` in Claude Code, choose `gitlab`, sign in in the browser.

Who supplies the account: the developer (their own GitLab account, a member of the project).

| Variable | What | Needed |
|---|---|---|
| `GITLAB_HOST` | The host of a self-managed GitLab, for example `gitlab.example.com` | Only when the project is not on `gitlab.com`. It is not a secret |

## What GitLab needs on its side

- GitLab says the MCP server must be allowed: for the top-level group on GitLab.com, for the instance on a self-managed GitLab.
- GitLab documents the server as generally available from GitLab 19.5, and on the Free tier from 19.2. An older self-managed GitLab may not have it.

## Read-only from GitLab 19.7

GitLab documents that the header `X-Gitlab-Mcp-Server-Read-Only` set to `true` limits the server to its read tools. The header needs GitLab 19.7 or newer. On an older self-managed GitLab the header is ignored and the server is not read-only: its write tools are offered. The rule tells the agent to use the read tools only and to call a write tool only when the user asks in the conversation. Write access is not an option of this piece. A developer who needs it adds their own entry in the local scope.

## Not verified

- The connection was not tried, on GitLab.com or on a self-managed host.
- That the read-only header works was not tried, on any GitLab version.
- GitLab's page names the server `GitLab` in its own example. This piece names it `gitlab`. The name is the developer's choice in Claude Code.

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
