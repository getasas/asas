# gitship: small, safe git delivery for this project (Windows PowerShell 5.1 or PowerShell 7).
# Load with:  . .\gitship\ship.ps1
# Commands:   ship -Message "type(scope): why" [-Push] [-DryRun]   cancel   stop   ship-client [-DryRun]
# No force-push anywhere. Merge requests use GitLab push options, so no token is needed.


function Get-ShipConfig {
    $root = (git rev-parse --show-toplevel 2>$null)
    if (-not $root) { throw 'Not inside a git repository.' }
    $path = Join-Path $root '.gitship.json'
    if (-not (Test-Path $path)) { throw "Missing $path" }
    $cfg = Get-Content $path -Raw | ConvertFrom-Json
    $cfg | Add-Member -NotePropertyName root -NotePropertyValue $root -Force
    return $cfg
}

function ship {
    param(
        [string]$Message,
        [switch]$Push,
        [switch]$NoMr,
        [switch]$DryRun
    )
    $cfg = Get-ShipConfig
    Push-Location $cfg.root
    try {
        if ($Message) {
            if ($Message -notmatch '^(feat|fix|docs|chore|test|refactor|style|perf|build|ci)(\([a-z0-9._/-]+\))?!?: .{3,}') {
                throw 'Message must look like: type(scope): summary  (feat, fix, docs, chore, test, refactor, style, perf, build, ci)'
            }
            if ($Message -match '(?i)co-authored-by|generated with') { throw 'No AI attribution in commit messages.' }
            # Commits tracked changes only. New files are never swept in: stage the ones you want with
            # `git add <file>` first (or ignore them), so scratch files and secrets cannot slip into a commit.
            $untracked = @(git ls-files --others --exclude-standard)
            if ($untracked.Count -gt 0) {
                Write-Host 'Untracked files (not committed by ship):'
                $untracked | ForEach-Object { Write-Host "  $_" }
                throw 'Stage the new files you want with: git add <file>  (or add them to .gitignore), then run ship -Message again.'
            }
            $dirty = git status --porcelain
            if (-not $dirty) {
                Write-Host 'Nothing to commit.'
            }
            elseif ($DryRun) {
                Write-Host 'DRY RUN, would commit:'
                git status --short
            }
            else {
                git add -u
                git commit -m $Message
                if ($LASTEXITCODE -ne 0) { throw "git commit failed (exit $LASTEXITCODE): nothing was committed or pushed." }
            }
        }

        if ($Push) {
            $branch = (git rev-parse --abbrev-ref HEAD).Trim()
            if ($branch -in @($cfg.baseBranch, 'master', 'main')) {
                throw "Refusing to push '$branch' directly. Work on a branch (feat/<slug>, fix/<slug>, task/<slug>) and open a merge request."
            }
            $gitArgs = @('push', '-u', $cfg.remote, $branch)
            if ($cfg.createMergeRequest -and -not $NoMr) {
                $title = (git log -1 --pretty=%s).Trim()
                $gitArgs += @('-o', 'merge_request.create', '-o', "merge_request.target=$($cfg.mrTargetBranch)", '-o', "merge_request.title=$title")
            }
            if ($DryRun) {
                Write-Host ("DRY RUN: git " + ($gitArgs -join ' '))
            }
            else {
                & git @gitArgs 2>&1 | ForEach-Object { Write-Host "$_" }
                if ($LASTEXITCODE -ne 0) { throw "git push failed (exit $LASTEXITCODE): nothing was shipped. Read the message above." }
                Write-Host "Pushed '$branch'."
            }
        }
    }
    finally { Pop-Location }
}

function cancel {
    $cfg = Get-ShipConfig
    Push-Location $cfg.root
    try {
        $count = [int](git rev-list --count HEAD)
        if ($count -le 1) { throw 'Only one commit: nothing to undo.' }
        $pushedTo = @(git branch -r --contains HEAD 2>$null | ForEach-Object { $_.Trim() } | Where-Object { $_ })
        if ($pushedTo.Count -gt 0) {
            throw ("The last commit is already pushed (" + ($pushedTo -join ', ') + "). Undoing it would need a force-push: make a new commit that fixes it instead (git revert HEAD).")
        }
        git reset --soft HEAD~1
        Write-Host 'Last commit undone, changes kept staged.'
    }
    finally { Pop-Location }
}

function stop {
    $cfg = Get-ShipConfig
    Push-Location $cfg.root
    try {
        $gitDir = (git rev-parse --git-dir).Trim()
        if (Test-Path (Join-Path $gitDir 'MERGE_HEAD')) { git merge --abort; Write-Host 'Merge aborted.'; return }
        if ((Test-Path (Join-Path $gitDir 'rebase-merge')) -or (Test-Path (Join-Path $gitDir 'rebase-apply'))) { git rebase --abort; Write-Host 'Rebase aborted.'; return }
        if (Test-Path (Join-Path $gitDir 'CHERRY_PICK_HEAD')) { git cherry-pick --abort; Write-Host 'Cherry-pick aborted.'; return }
        if (Test-Path (Join-Path $gitDir 'REVERT_HEAD')) { git revert --abort; Write-Host 'Revert aborted.'; return }
        Write-Host 'Nothing to abort.'
    }
    finally { Pop-Location }
}

# Sends only the contents of the app folder (default backend/) to the client repository.
# The split is deterministic, so later pushes fast-forward and no force is ever needed.
function ship-client {
    param([switch]$DryRun)
    $cfg = Get-ShipConfig
    Push-Location $cfg.root
    $tmp = 'ship-client-tmp'
    try {
        $prefix = $cfg.appFolder
        $remote = $cfg.clientRemote
        if (-not (git remote | Where-Object { $_ -eq $remote })) {
            throw "Remote '$remote' is not set. Add it: git remote add $remote <client-repo-url>"
        }
        if (git status --porcelain) { throw 'Commit your changes first (ship -Message ...).' }

        git branch -D $tmp 2>$null | Out-Null
        git subtree split --prefix=$prefix -b $tmp 2>&1 | Out-Null
        if ($LASTEXITCODE -ne 0) { throw 'git subtree split failed.' }

        $top = @(git ls-tree --name-only $tmp)
        $bad = @($top | Where-Object { $cfg.clientForbidden -contains $_ })
        if ($bad.Count -gt 0) {
            throw ("Forbidden items would reach the client repository: " + ($bad -join ', '))
        }

        $files = @(git ls-tree -r --name-only $tmp)
        Write-Host ("Client export: {0} files, top level: {1}" -f $files.Count, ($top -join ', '))

        Write-Host 'Note: the client receives the whole git history of the app folder (every past commit and message under it), not only the current files.'
        if ($DryRun) { Write-Host 'DRY RUN: nothing pushed.'; return }
        git push $remote "${tmp}:$($cfg.clientBranch)" 2>&1 | ForEach-Object { Write-Host "$_" }
        if ($LASTEXITCODE -ne 0) { throw "git push to '$remote' failed (exit $LASTEXITCODE): the client did not receive this export." }
    }
    finally {
        git branch -D $tmp 2>$null | Out-Null
        Pop-Location
    }
}
