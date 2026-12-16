# gitship

Small git delivery helper for bash and zsh (Mac, Linux, Git Bash on Windows). Load it in a terminal at the project root: `. ./gitship/ship.sh`

Loading it defines the commands below as shell functions. Running the file as a program does nothing. Each command runs in a subshell: it never changes the folder or the options of your terminal.

| Command | What it does |
|---|---|
| `ship -Message "feat(auth): add login"` | For your own hand changes (the agent commits its work itself). Commits tracked changes only; when untracked files exist it lists them and stops, so stage the new files you want with `git add <file>` first. The message must follow `type(scope): summary` (lowercase type) and carry no AI attribution. |
| `ship -Push` | Pushes the current branch (never `main`/`master`, never forced) and opens a merge request into `mrTargetBranch` (`{{BASE_BRANCH}}`) through GitLab push options. Stops with an error if the push fails. `-NoMr` skips the MR, `-DryRun` shows the command. |
| `cancel` | Undoes the last commit and keeps the changes. Refuses when that commit is already pushed (use `git revert HEAD` then). |
| `stop` | Aborts a stuck merge, rebase, cherry-pick or revert. |
| `ship-client` | Sends the contents of `backend/` (and only that) to the client remote `{{CLIENT_REMOTE}}`, branch `clientBranch` (the staging branch; `stagingBranch` and `productionBranch` name the client repo's two deploy branches, `{{STAGING_BRANCH}}` and `{{PRODUCTION_BRANCH}}`). `-DryRun` lists what would be sent. |

The flags can also be written the usual bash way: `--message` (or `-m`), `--push`, `--no-mr`, `--dry-run`.

## What reaches the client

- `clientForbidden` in `.gitship.json` is a **denylist**, not an allowlist: `ship-client` refuses only when one of those names sits at the top of the `backend/` export. Anything else inside `backend/` is sent. Keep secrets and internal notes out of `backend/`.
- `ship-client` uses `git subtree split`, so the client receives the **whole history** of `backend/`: every past commit that touched it, with its message and author. A secret committed once and deleted later is still in that history. Check with `ship-client -DryRun` and `git log -- backend` before the first export.
- `ship-client` stops when it cannot read `clientForbidden`, or when the list is empty.

Settings live in `.gitship.json`. The agent never runs these; the user ships.

Everything outside `backend/` (the project docs, any agent files, this tool) never reaches the client repository. `stagingBranch` and `productionBranch` must name the branches the servers deploy from.

## What it needs

- bash or zsh.
- git, with `git subtree` (part of Git for Windows and of git on a Mac; some Linux systems ship it as a separate package named `git-subtree`).
- `grep`, `sed` and `tr`, which every such system has. It does not need jq: it reads `.gitship.json` with them, so keep that file as plain as it ships (one flat object, string values without `"` inside them).

The merge request is opened by GitLab push options. On a host that is not GitLab set `createMergeRequest` to `false` in `.gitship.json` and open the request by hand.

`cancel` and `stop` are short names. If your system has a program with one of these names, the function wins in a terminal where the helper is loaded.

## First setup

1. Remotes: `{{REMOTE}}` is the agency repository (the whole project); `{{CLIENT_REMOTE}}` is the client repository, which receives only `backend/`. The user adds them: `git remote add {{REMOTE}} <agency-repo-url>` and `git remote add {{CLIENT_REMOTE}} <client-repo-url>`. Check with `git remote -v`.
2. `.gitship.json`: confirm `remote`, `baseBranch`, `mrTargetBranch`, `clientRemote` and `clientBranch` match the real repositories (projects start on `{{BASE_BRANCH}}`, so the merge request target is `{{BASE_BRANCH}}`; the client branch is `{{STAGING_BRANCH}}`). `clientForbidden` must keep the names it ships with.
3. Load the helper in the user's terminal: `. ./gitship/ship.sh`. To have it in every new terminal, add that line with the full path of the file to `~/.bashrc` or `~/.zshrc`.
4. Run `ship-client -DryRun` once to prove nothing forbidden would reach the client.
