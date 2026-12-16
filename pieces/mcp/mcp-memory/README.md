# mcp-memory

A shared memory for the agent, kept by Mem0's hosted service. The agent searches what earlier sessions saved about the project, and saves a new note only when the user asks.

Official source (read 2026-12-13): https://docs.mem0.ai/platform/mem0-mcp

## What this piece adds

| File | What |
|---|---|
| `.mcp.json` | The server `mem0`: `https://mcp.mem0.ai/mcp` (HTTP) |
| `.claude/rules/mcp-memory.md` | When the agent uses it and what it must not do |

Mem0's page names the server `mem0-mcp` in its own examples. This piece names it `mem0`. The name is the developer's choice in Claude Code.

## Keys

None in the project. Mem0 documents browser sign-in as the default: the first use opens a browser window to authorize. Open `/mcp` in Claude Code, choose `mem0`, sign in.

Mem0 also documents an API key (`MEM0_API_KEY`) as a bearer token for clients without a browser. This piece does not use it.

Who supplies the account: the team lead decides which Mem0 account the project uses, and gives the developer access.

## What leaves the machine

Everything the agent saves goes to Mem0. The rule forbids secrets, personal data, client data and source code, and lets the agent save only when the user asks. **Ask the client before you choose this piece** when the contract limits where project information may be kept.

The piece is marked `legal` because project information is written to an outside hosted service. Choosing it needs the project owner's acknowledgement: the plan file must list it under `acknowledged`.

## Not read-only

A memory that cannot be written is of no use, so this server is not read-only. The rule limits writing instead: only on the user's request, never a delete without one.

## Not verified

- The connection was not tried.
- How Mem0 separates the memories of two projects under one account. Until that is known, use one account or one Mem0 project per client project.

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
