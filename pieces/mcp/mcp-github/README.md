# mcp-github

GitHub's remote MCP server, at its read-only address. The agent reads repositories, pull requests, issues and workflow runs.

Official sources (read 2026-12-13):

- https://github.com/github/github-mcp-server (README)
- https://github.com/github/github-mcp-server/blob/main/docs/remote-server.md (the `/readonly` address)
- https://github.com/github/github-mcp-server/blob/main/docs/installation-guides/install-claude.md (Claude Code)

## What this piece adds

| File | What |
|---|---|
| `.mcp.json` | The server `github`: `https://api.githubcopilot.com/mcp/readonly` (HTTP), header `Authorization: Bearer ${GITHUB_PAT}` |
| `.claude/rules/mcp-github.md` | When the agent uses it and what it must not do |

## Keys

| Name | What | Who supplies it |
|---|---|---|
| `GITHUB_PAT` | A GitHub personal access token | The developer (their own account, with access to the project's repository) |

`GITHUB_PAT` is the name GitHub's Claude guide uses for the variable. Give the token read access only, to the project's repositories only.

Set it on the machine, never in a file of the project:

- Windows: `setx GITHUB_PAT "<token>"`, then open a new terminal.
- macOS and Linux: `export GITHUB_PAT="<token>"` in your shell profile.

With the variable missing the project still opens. Claude Code shows a missing-variable warning for the server in `claude mcp list`, and the connection fails.

## Read-only by default

GitHub documents that `/readonly` at the end of the address offers only the tools that read. Write access is not an option of this piece. A developer who needs it adds their own entry in the local scope.

## Not verified

- The connection was not tried.
- Claude Code reads some credential variables as empty in a remote server's headers. Its documentation gives examples, not a full list. If the connection fails with the variable set, copy the token into a variable with another name and change your local entry.
- The exact token permissions GitHub needs for each read tool.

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
