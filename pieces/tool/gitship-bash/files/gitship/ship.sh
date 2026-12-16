# gitship: small, safe git delivery for this project (bash or zsh; Mac, Linux, Git Bash on Windows).
# Load with:  . ./gitship/ship.sh        (it defines functions; running it as a program does nothing)
# Commands:   ship -Message "type(scope): why" [-Push] [-NoMr] [-DryRun]   cancel   stop   ship-client [-DryRun]
# No force-push anywhere. Merge requests use GitLab push options, so no token is needed.
# Needs: git (with "git subtree" for ship-client), grep, sed, tr. No jq.
#
# Every command runs in a subshell, so it never changes the folder or the options of your shell.

_gitship_fail() {
  printf 'gitship: %s\n' "$*" >&2
  return 1
}

# One value of .gitship.json (a string or true/false) by key. Empty when the key is missing.
_gitship_get() {
  tr -d '\r\n' < "$GITSHIP_FILE" \
    | grep -E -o "\"$1\"[[:space:]]*:[[:space:]]*(\"[^\"]*\"|[a-z0-9]+)" \
    | head -n 1 \
    | sed -e 's/^[^:]*:[[:space:]]*//' -e 's/^"//' -e 's/"$//'
}

# The names of a list of strings in .gitship.json, one per line.
_gitship_list() {
  tr -d '\r\n' < "$GITSHIP_FILE" \
    | grep -E -o "\"$1\"[[:space:]]*:[[:space:]]*\[[^]]*\]" \
    | sed -e 's/^[^[]*\[//' -e 's/\]$//' \
    | tr ',' '\n' \
    | sed -e 's/^[[:space:]]*"//' -e 's/"[[:space:]]*$//' -e '/^[[:space:]]*$/d'
}

# Reads the settings and moves to the project root. Call it only inside a command's subshell.
_gitship_load() {
  GITSHIP_ROOT=$(git rev-parse --show-toplevel 2>/dev/null) || GITSHIP_ROOT=''
  [ -n "$GITSHIP_ROOT" ] || { _gitship_fail 'Not inside a git repository.'; return 1; }
  GITSHIP_FILE="$GITSHIP_ROOT/.gitship.json"
  [ -f "$GITSHIP_FILE" ] || { _gitship_fail "Missing $GITSHIP_FILE"; return 1; }
  cd "$GITSHIP_ROOT" || return 1
  GITSHIP_REMOTE=$(_gitship_get remote)
  GITSHIP_BASE=$(_gitship_get baseBranch)
  GITSHIP_CREATE_MR=$(_gitship_get createMergeRequest)
  GITSHIP_MR_TARGET=$(_gitship_get mrTargetBranch)
  GITSHIP_APP=$(_gitship_get appFolder)
  GITSHIP_CLIENT_REMOTE=$(_gitship_get clientRemote)
  GITSHIP_CLIENT_BRANCH=$(_gitship_get clientBranch)
  if [ -z "$GITSHIP_REMOTE" ] || [ -z "$GITSHIP_BASE" ]; then
    _gitship_fail "Cannot read remote and baseBranch from $GITSHIP_FILE"
    return 1
  fi
}

ship() (
  message=''; push=0; nomr=0; dry=0
  while [ $# -gt 0 ]; do
    case "$1" in
      -Message|-m|--message)
        [ $# -ge 2 ] || { _gitship_fail "$1 needs the commit message."; exit 1; }
        message=$2; shift 2 ;;
      -Push|--push) push=1; shift ;;
      -NoMr|--no-mr) nomr=1; shift ;;
      -DryRun|--dry-run) dry=1; shift ;;
      -*) _gitship_fail "Unknown option: $1 (use -Message \"...\", -Push, -NoMr, -DryRun)"; exit 1 ;;
      *)
        [ -z "$message" ] || { _gitship_fail "Unexpected argument: $1"; exit 1; }
        message=$1; shift ;;
    esac
  done
  _gitship_load || exit 1

  if [ -n "$message" ]; then
    if ! printf '%s\n' "$message" | head -n 1 | grep -E -q '^(feat|fix|docs|chore|test|refactor|style|perf|build|ci)(\([a-z0-9._/-]+\))?!?: .{3,}'; then
      _gitship_fail 'Message must look like: type(scope): summary  (feat, fix, docs, chore, test, refactor, style, perf, build, ci)'
      exit 1
    fi
    if printf '%s\n' "$message" | grep -E -i -q 'co-authored-by|generated with'; then
      _gitship_fail 'No AI attribution in commit messages.'
      exit 1
    fi
    # Commits tracked changes only. New files are never swept in: stage the ones you want with
    # `git add <file>` first (or ignore them), so scratch files and secrets cannot slip into a commit.
    untracked=$(git ls-files --others --exclude-standard)
    if [ -n "$untracked" ]; then
      echo 'Untracked files (not committed by ship):'
      printf '%s\n' "$untracked" | sed 's/^/  /'
      _gitship_fail 'Stage the new files you want with: git add <file>  (or add them to .gitignore), then run ship -Message again.'
      exit 1
    fi
    if [ -z "$(git status --porcelain)" ]; then
      echo 'Nothing to commit.'
    elif [ "$dry" = 1 ]; then
      echo 'DRY RUN, would commit:'
      git status --short
    else
      git add -u || { _gitship_fail 'git add failed: nothing was committed or pushed.'; exit 1; }
      git commit -m "$message" || { _gitship_fail 'git commit failed: nothing was committed or pushed.'; exit 1; }
    fi
  fi

  if [ "$push" = 1 ]; then
    branch=$(git rev-parse --abbrev-ref HEAD) || exit 1
    if [ "$branch" = HEAD ]; then
      _gitship_fail 'Refusing to push: no branch is checked out (detached HEAD).'
      exit 1
    fi
    if [ "$branch" = "$GITSHIP_BASE" ] || [ "$branch" = master ] || [ "$branch" = main ]; then
      _gitship_fail "Refusing to push '$branch' directly. Work on a branch (feat/<slug>, fix/<slug>, task/<slug>) and open a merge request."
      exit 1
    fi
    set -- push -u "$GITSHIP_REMOTE" "$branch"
    if [ "$GITSHIP_CREATE_MR" = true ] && [ "$nomr" = 0 ]; then
      title=$(git log -1 --pretty=%s)
      set -- "$@" -o merge_request.create -o "merge_request.target=$GITSHIP_MR_TARGET" -o "merge_request.title=$title"
    fi
    if [ "$dry" = 1 ]; then
      echo "DRY RUN: git $*"
    else
      git "$@" || { _gitship_fail 'git push failed: nothing was shipped. Read the message above.'; exit 1; }
      echo "Pushed '$branch'."
    fi
  fi
)

cancel() (
  _gitship_load || exit 1
  count=$(git rev-list --count HEAD 2>/dev/null) || count=0
  if [ "$count" -le 1 ]; then
    _gitship_fail 'Only one commit: nothing to undo.'
    exit 1
  fi
  pushed=$(git branch -r --contains HEAD 2>/dev/null | sed -e 's/^[[:space:]]*//' -e '/^$/d' | tr '\n' ' ')
  if [ -n "$pushed" ]; then
    _gitship_fail "The last commit is already pushed (${pushed% }). Undoing it would need a force-push: make a new commit that fixes it instead (git revert HEAD)."
    exit 1
  fi
  git reset --soft HEAD~1 || exit 1
  echo 'Last commit undone, changes kept staged.'
)

stop() (
  _gitship_load || exit 1
  git_dir=$(git rev-parse --git-dir) || exit 1
  if [ -f "$git_dir/MERGE_HEAD" ]; then git merge --abort && echo 'Merge aborted.'; exit $?; fi
  if [ -d "$git_dir/rebase-merge" ] || [ -d "$git_dir/rebase-apply" ]; then git rebase --abort && echo 'Rebase aborted.'; exit $?; fi
  if [ -f "$git_dir/CHERRY_PICK_HEAD" ]; then git cherry-pick --abort && echo 'Cherry-pick aborted.'; exit $?; fi
  if [ -f "$git_dir/REVERT_HEAD" ]; then git revert --abort && echo 'Revert aborted.'; exit $?; fi
  echo 'Nothing to abort.'
)

# Sends only the contents of the app folder (default backend/) to the client repository.
# The split is deterministic, so later pushes fast-forward and no force is ever needed.
ship-client() (
  dry=0
  while [ $# -gt 0 ]; do
    case "$1" in
      -DryRun|--dry-run) dry=1; shift ;;
      *) _gitship_fail "Unknown option: $1 (use -DryRun)"; exit 1 ;;
    esac
  done
  _gitship_load || exit 1
  tmp='ship-client-tmp'
  if [ -z "$GITSHIP_APP" ] || [ -z "$GITSHIP_CLIENT_REMOTE" ] || [ -z "$GITSHIP_CLIENT_BRANCH" ]; then
    _gitship_fail "Cannot read appFolder, clientRemote and clientBranch from $GITSHIP_FILE"
    exit 1
  fi
  forbidden=$(_gitship_list clientForbidden)
  if [ -z "$forbidden" ]; then
    _gitship_fail "clientForbidden in $GITSHIP_FILE is empty or cannot be read. It must keep the names it ships with."
    exit 1
  fi
  if ! git remote | grep -F -x -q -- "$GITSHIP_CLIENT_REMOTE"; then
    _gitship_fail "Remote '$GITSHIP_CLIENT_REMOTE' is not set. Add it: git remote add $GITSHIP_CLIENT_REMOTE <client-repo-url>"
    exit 1
  fi
  if [ -n "$(git status --porcelain)" ]; then
    _gitship_fail 'Commit your changes first (ship -Message ...).'
    exit 1
  fi

  git branch -D "$tmp" >/dev/null 2>&1
  _gitship_client_export "$tmp" "$dry" "$forbidden"
  result=$?
  git branch -D "$tmp" >/dev/null 2>&1
  exit $result
)

# The work of ship-client between creating and deleting the temporary branch.
_gitship_client_export() {
  tmp=$1; dry=$2; forbidden=$3
  git subtree split --prefix="$GITSHIP_APP" -b "$tmp" >/dev/null 2>&1 || { _gitship_fail 'git subtree split failed.'; return 1; }

  top=$(git ls-tree --name-only "$tmp") || return 1
  # Names are compared without case, so .ENV is caught as .env is.
  bad=$(printf '%s\n' "$top" | tr '[:upper:]' '[:lower:]' | grep -F -x -f <(printf '%s\n' "$forbidden" | tr '[:upper:]' '[:lower:]') | tr '\n' ' ')
  if [ -n "$bad" ]; then
    _gitship_fail "Forbidden items would reach the client repository: ${bad% }"
    return 1
  fi

  count=$(git ls-tree -r --name-only "$tmp" | grep -c '')
  echo "Client export: $count files, top level: $(printf '%s\n' "$top" | tr '\n' ' ')"
  echo 'Note: the client receives the whole git history of the app folder (every past commit and message under it), not only the current files.'
  if [ "$dry" = 1 ]; then
    echo 'DRY RUN: nothing pushed.'
    return 0
  fi
  git push "$GITSHIP_CLIENT_REMOTE" "$tmp:$GITSHIP_CLIENT_BRANCH" || { _gitship_fail "git push to '$GITSHIP_CLIENT_REMOTE' failed: the client did not receive this export."; return 1; }
}
