# ai-gitship-bash

Tells the agent how delivery works with the bash delivery tool: it ends a finished task with the `ship -Push` command for the user and never runs it itself.

Kind: `ai`. It replaces `ai-gitship`: the two conflict. It comes with the bash tool: `--module gitship-bash,ai-gitship-bash --without gitship` (leaving out `gitship` also leaves out `ai-gitship`). It is in no workspace preset.

Needs: `ai-git`, `gitship-bash`.

## What it adds

| File | What |
|---|---|
| `.claude/rules/ship-message.md` | The same rule as `ai-gitship`, with the bash way to load the tool (`. ./gitship/ship.sh`). |
| `.claude/settings.json` (its part) | Deny rules: the agent cannot run `ship` or `ship-client` in Bash, and cannot load the tool in its own shell. |

## Limit

The deny rules match the command text. They stop the direct forms. The real guard against a push by the agent stays the `git push` deny rule of `ai-git`.

## Not verified

The deny rules were not tried in a Claude Code session.
