# mcp-docs

A documentation server for the agent: Context7 (by Upstash). The agent looks up the current documentation of a library before it writes code against it.

Official sources (read 2026-12-13):

- https://github.com/upstash/context7 (README: the address `https://mcp.context7.com/mcp`)
- https://context7.com/docs/resources/all-clients (Claude Code)

## What this piece adds

| File | What |
|---|---|
| `.mcp.json` | The server `context7`: `https://mcp.context7.com/mcp` (HTTP) |
| `.claude/rules/mcp-docs.md` | When the agent uses it and what it must not do |

## Keys

None in the project. The README calls an API key "recommended": a free key gives a higher rate limit. So the piece ships the entry without a key.

A developer who wants the higher limit keeps a personal entry in the local scope. Context7 documents the header `Authorization: Bearer <key>`:

```
claude mcp add --scope local --transport http context7 https://mcp.context7.com/mcp --header "Authorization: Bearer <key>"
```

The local entry wins over the project entry of the same name. The key never enters the project.

## What leaves the machine

The agent's questions (a library name and a topic) go to Context7. The rule forbids project code, client names and secrets in a question.

## Not verified

- The connection was not tried, with or without a key.
- That the server answers without a key is read from the README's wording ("recommended"), not from a statement that says so directly.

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
