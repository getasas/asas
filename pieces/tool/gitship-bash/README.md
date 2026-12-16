# gitship-bash

The bash port of the `gitship` delivery helper: `gitship/ship.sh` with `ship`, `cancel`, `stop` and `ship-client`, and its settings in `.gitship.json`. Same commands, same flags, same safety rules as the PowerShell tool. For teams on a Mac, on Linux or in Git Bash.

Kind: `tool`. It replaces `gitship`: the two conflict, so choose it with `--module gitship-bash --without gitship` (or `modules` and `without` in a plan). It is in no workspace preset.

With an AI layer, take the agent rule too: `--module gitship-bash,ai-gitship-bash --without gitship`. Leaving out `gitship` also leaves out `ai-gitship`, which needs it.

Needs: `git-core`.

## What it adds

| File | What |
|---|---|
| `gitship/ship.sh` | The functions. Loaded with `. ./gitship/ship.sh`. |
| `gitship/README.md` | The commands, what reaches the client, what the tool needs, "First setup". |
| `.gitship.json` | The settings (the same file as the PowerShell tool's). |

## Safety rules it keeps

- No force-push anywhere.
- `ship -Push` refuses the base branch, `main` and `master`.
- `ship -Message` commits tracked changes only and stops when untracked files exist. It refuses a message that is not `type(scope): summary` or that carries AI attribution.
- `cancel` refuses to undo a commit that is already pushed.
- `ship-client` refuses a dirty tree, a missing remote, and any top-level name of the export that is in `clientForbidden`.

## Differences from the PowerShell tool

- The commit type must be lowercase (PowerShell compares without case).
- `ship -Push` also refuses a detached HEAD.
- `ship-client` stops when `clientForbidden` is empty or cannot be read. The file is read without a JSON parser, so a failed read must not look like "nothing is forbidden".
- The flags also have bash spellings (`--push`, `--dry-run`).

## Machine

bash or zsh, git with `git subtree`, and `grep`, `sed`, `tr`. No jq.

## Not verified

Tried once in Git Bash on Windows: the message checks, the untracked-files stop, the dry runs of commit and push, the refusal to push `main`, `cancel` and `stop`. Not tried: the export of `ship-client` (the split, the forbidden-name check, the push), a real push with merge request options, zsh, a Mac, Linux.
