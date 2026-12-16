---
description: The agent never pushes or touches a remote; the user ships
---

# No agent push

- Never run `git push`, a delivery command that pushes, or change remotes (`git remote add`, `set-url`, `remove`).
- Never open, close or merge a merge request, and never write to the GitLab or GitHub API (branches, settings, protection).
- Read-only remote commands are fine: `git fetch`, `git ls-remote`, `git remote -v`, `git branch -r`.
- Local commits are allowed and expected (see `auto-commit`).
- Do not work around this: no pushing from a scratch repo or another folder.
- Never print, log or write a token or credential (`GITLAB_TOKEN`, credential manager entries, verbose curl traces).
- If a remote action is needed, give the user the exact command to run. Run it yourself only when the user explicitly says to run it now; that approval covers that one action only.
- Commit messages and merge request text carry no AI mention.
