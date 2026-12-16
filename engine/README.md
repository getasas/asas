# Kit engine (PHP)

The cross-platform engine of Asas. It runs as `asas` when installed with Composer (`composer global config repositories.asas vcs https://github.com/getasas/asas`, then `composer global require "asas/asas:~1.0@beta"`), and as `kit` in the kit's own repository (`php engine/bin/kit ...`); texts and `--version` say which. `asas` with nothing after it opens the web page when a person is at a terminal; `asas doctor` checks this machine and says how to fix what is missing; `asas path` prints the kit's folder (the Claude skills use it); `asas update-self` tells a Composer install to run `composer global update asas/asas`.

Needs PHP 8.3 or newer with `json` and `mbstring`. No composer step for users: `vendor/` is committed (production packages only).

```
engine/bin/kit plan:check <plan.json> [--json]    check a plan file (same codes, messages and exit code as tools/check-plan.ps1)
engine/bin/kit catalog [--json]                    the modules, presets and options (same data as catalog.index.json)
engine/bin/kit new <name> [--dry-run [--json]]     create a project, as the PowerShell installer does (or show what it would install); see below
engine/bin/kit doctor [--json]                       PHP, extensions, Composer, git and a free port, each failure with its fix
engine/bin/kit path                                  print the kit's own folder
engine/bin/kit ui [--port] [--no-open] [--allow <dir>]   local plan-review page (web/README.md)
engine/bin/kit wizard [--plan <file>] [--allow <dir>]  terminal wizard: the same steps as the page (see "kit wizard")
engine/bin/kit add <piece>... [--option] [--gateway] [--acknowledge] [--skip-install] [--events <file>]   add a module or piece to a project (see "kit add")
engine/bin/kit remove <piece> [--dry-run] [--json]   remove a piece that is not a backend module
engine/bin/kit status [--json]                     the project against the kit
engine/bin/kit update [piece] [--dry-run] [--json] update the installed pieces (not backend modules)
engine/bin/kit adopt [--dry-run] [--json]          record the file hashes of a project made with lock version 1
engine/bin/kit brd:text <file or folder> [--out <file>] [--json]   a BRD to one UTF-8 text file (see "BRD text and quote check")
engine/bin/kit plan:quotes <plan> [--text <file>] [--no-stamp] [--json] [--date]   check the quotes of a plan, stamp quoteCheck
engine/bin/kit mcp [--allow <dir>]                 local MCP server over stdio (see "kit mcp")
engine/bin/kit install-skills [--dry-run] [--target <dir>]   copy the kit's own skills into the Claude skills folder
engine/bin/kit update-self [--to <tag>|main] [--dry-run] [--remote <name>]   move the kit folder to a newer version tag
```

The ten commands from `add` down were built on 2026-12-13; the full test suite passed on 2026-12-14 (377 tests, Windows, PHP 8.4). Their tests use throwaway projects made with `--skip-install` and stand-ins for the outside world: what has not been run for real is in the kit `README.md`, "Verified and not verified". The builders' notes, with every choice made without a council and what was not verified: `docs/pieces/build-notes/`.

`kit ui:review <plan.json> --destination <empty folder>` is hidden: it is the page's `/api/review` in one process (`plan:check --json`, then `new --dry-run --json` only when the check is ok), printed as `{"check": ..., "preview": ... or null}`, each part the same text the command alone prints.

On Windows use `engine\bin\kit.bat` (set `KIT_PHP` to use a php that is not the one on the PATH).

## Layout

| Path | What |
|---|---|
| `src/Catalog/` | module.json index, contract check, dependency resolution, the catalog.index.json data |
| `src/Project/` | `kit new`: `NewProjectInput`, `NewProjectPreparer` (the checks of the PowerShell installer before it creates anything), `DryRun` (the -DryRun block and its JSON) |
| `src/Install/` | `kit new` without `--dry-run`: `Installer` (the steps), `Events` (NDJSON, log, cancel file, heartbeat), `ModuleFiles`, `Handover`, `JsonMerge`, `PsJson` (PowerShell 5.1 JSON layout), `Fs` (copy and junction-safe delete). In a project that exists: `Adder`, `Remover`, `Updater`, `Adopter`, `ProjectState` (opens the profile and lock, clean-tree check, the one commit), `ProjectStatus`, `PieceFiles` (where a piece's files come from, placeholders, hashes, the `.kit-new` rule) |
| `src/Catalog/Lint.php`, `TranslationLint.php` | `kit catalog --lint`: piece ownership and names; `TranslationLint` adds the Arabic line checks (`L_TR_*`) |
| `src/Brd/` | `kit brd:text` and `kit plan:quotes`: `DocxText`, `BrdText`, `QuoteForm`, `QuoteChecker`, `QuoteResult`, `Utf8` |
| `src/Mcp/` | `kit mcp`: `Server` (JSON-RPC over stdio), `Tools` (the six tools), `EngineBridge` (the engine's `--json` commands in process), `RpcError`, `ToolError` |
| `src/Plan/` | `PlanChecker` (port of `Test-KitPlan`), `Options` (option resolution and warnings), `PlanResult` |
| `src/Process/Runner.php` | runs external commands with an argument array (`proc_open`), streams lines, finds `composer` and `git` |
| `src/Support/Ps.php` | the PowerShell behaviours the port copies (case-insensitive compare, `[string]` casts, culture sort) |
| `src/Support/LocalDate.php` | today's local date for the files a project gets (asked from the system once, `--date` wins) |
| `../web/` | the local plan-review page that `kit ui` serves (built on the engine) |
| `src/preflight.php` | startup check, plain PHP so it also runs on an old PHP |
| `../schema/plan.schema.json` | JSON Schema of the plan file (shape only; the engine's check is the authority) |

## Pieces and workspaces (2026-12-13)

The catalog holds backend modules (`modules-optional/`) and pieces of the kinds `ai`, `docs`, `tool` and `mcp` (`pieces/<kind>/<name>/piece.json`, [docs/PIECE-CONVENTIONS.md](../docs/PIECE-CONVENTIONS.md)). A project starts from a backend preset plus a workspace (`profiles/workspace/full.json` or `none.json`):

```
php engine/bin/kit new acme --workspace none          # no AI layer: no .claude/
php engine/bin/kit new acme --without gitship         # one piece out; ai-gitship goes with it
php engine/bin/kit new acme --option git-core.production-branch=main
php engine/bin/kit new acme --module gitship-bash,ai-gitship-bash --without gitship   # a variant in place of the piece it replaces
php engine/bin/kit new acme --module mcp-laravel-boost,mcp-gitlab                     # MCP server pieces (in no preset)
php engine/bin/kit catalog --lint                     # every template file has one owner; no text names something not installed; every message has its Arabic line
php engine/bin/kit catalog --write                    # rewrite catalog.index.json (the file agents read); --check says if it is stale
```

How it installs: the template is copied, then the files of the pieces that were not chosen are removed (each `piece.json` lists the template files it owns); the step `merge` builds `.claude/settings.json` from the `merge/` folders of the chosen pieces (`src/Install/JsonMerge.php`); an option with `var` fills a placeholder (`{{BASE_BRANCH}}`). `kit.profile.json` and `kit.lock.json` (lock version 2) record `workspace` and `pieces`, and the lock records `files` (path, piece, sha256 of each kit file). The lint is `src/Catalog/Lint.php`; it also reads a piece's own `files/` and, through `TranslationLint`, checks that every message of the shell and of a translated module has its Arabic line (`L_TR_*`).

**The PowerShell scripts are frozen.** `the PowerShell installer` stops with a pointer to `kit new`. `catalog.index.json` is written by `kit catalog --write`, not by `tools/build-catalog-index.ps1`. The parity scripts below (`parity.php`, `dry-run-parity.php`, `install-parity.php`) compare the engine with PowerShell and no longer apply to new features: the golden snapshot replaces them. They and the PowerShell scripts are removed later (pieces phase 6).

## Tests

Test tools live in `dev/` so the committed `vendor/` holds no dev packages:

```
cd engine/dev && composer install          # once; dev/vendor is not committed
cd engine && php dev/vendor/phpunit/phpunit/phpunit -c phpunit.xml
php engine/tests/parity.php                # engine vs the PowerShell oracle on every plan it finds (needs PowerShell; about 4 minutes)
php engine/tests/dry-run-parity.php        # kit new --dry-run vs the PowerShell installer -DryRun: the same plans plus command-line cases (about 7 minutes)
php engine/tests/tree-diff.php <a> <b>     # compare two project folders for the P4 install parity (missing, added, changed files)
php engine/tests/golden.php                # is a default project still the approved one? five setups, about 1 minute, no composer or database
php engine/tests/install-parity.php        # kit new vs the PowerShell installer: -SkipInstall trees and git state of the matrix setups (bare, standard, everything, each ready module); --only, --plan, --full
```

`tree-diff.php` ignores only what `TREE_DIFF_IGNORE` lists: the folders vendor/, node_modules/, .git/; generated secrets (APP_KEY, JWT_SECRET); the creation date written for `{{DATE}}`; the Postman collection's random id and generation time; and each folder's own absolute path; `kit.lock.json` when only the engine's folder has it; and the content of `backend/storage/logs/laravel.log` (git-ignored artisan run log). Two `the PowerShell installer -SkipInstall` runs of the same plan compare as equal.

**Golden snapshot** (`tests/golden.php`, saved files in `tests/golden/`): for bare, standard, everything, the same without the AI layer (`standard-none`, `bare-none`), one piece left out (`standard-no-gitship`) and the two golden plans it runs `kit new --skip-install --date 2000-01-01` and compares every file of the new project (sha256 of its content), three git facts and the `--dry-run` output with the saved snapshot. A difference names the files. When a change to a new project is intended (a template or module file, a module version), run `php engine/tests/golden.php --update` and commit `tests/golden/` in the same commit, saying why the project changed; there is no ignore list. Before hashing it makes equal only: line endings, the project's and the kit's own paths, and the kit's commit, tag and describe text. The kit version is not hidden. `--only=standard,bare` runs some setups, `--keep` keeps the folders. Not run on macOS or Linux yet.

`tests/parity-plans.php` collects the plans both parity scripts run. The dry-run parity compares the printed lines and the exit code, with three normalisations listed at the top of the script: a thrown PowerShell error is compared by its message (not the position and CategoryInfo lines around it), a message naming a the PowerShell installer parameter (`-Option`) is compared with the `kit new` flag (`--option`, `NewProjectPreparer::FLAGS`), and the E_PLAN_JSON parser text as in parity.php.

## kit new

`kit new` takes the inputs of the PowerShell installer: the name (argument or `--name`), `--client`, `--destination`, `--module` and `--without` (repeatable or comma-separated), `--gateway`, `--option module.key=value` (repeatable), `--preset standard|bare`, `--country`, `--plan <file>`, `--dry-run`, `--skip-install`, plus `--events <file>`, `--replace-failed` and `--date YYYY-MM-DD` (the creation date to write instead of today; for tests and repeatable runs, refused when it is not a real date). It runs the same checks in the same order with the same messages. `--dry-run` prints the block of `the PowerShell installer -DryRun`; `--dry-run --json` prints the same data as one object for the faces:

```
{ ok, dryRun, project, client, preset, country, destination, target, plan (file or null),
  modules: [{ name, version, type, source: plan|added|preset|chosen, reason }],
  leftOut: [{ name, reason }], options: [{ id, value, source: plan|chosen|default, reason }], env: { KEY: value },
  clientMustProvide: [{ module, text }], assumptions (null without a plan), customWork: [{ need, quote, planned }] (null without a plan),
  warnings, errors }
```

A refusal prints `{ ok: false, errors, warnings }` with exit code 1.

Without `--dry-run` it installs (P4, `src/Install/`): the steps of the PowerShell installer from line 159 on, the same files in the same order (`tests/install-parity.php` checks it), plus `kit.lock.json`:

```
{ lockVersion: 1, kit: { version (from VERSION), commit, tag (nearest tag: git describe --tags --abbrev=0),
  describe (git describe --tags --always, e.g. v0.9.0-14-g5fed11b) }, engine: "php", createdAt (YYYY-MM-DD), project, client,
  preset, country, modules: [{ name, version, type }], links, options, plan ("kit.plan.json" or null) }
```

`tag` and `describe` are null when the kit is not a git checkout. The creation date (`{{DATE}}`, `createdAt`, `docs/current-status.md`) is today on this machine as the PowerShell installer writes it: `src/Support/LocalDate.php` asks the system once per install (PowerShell `Get-Date` on Windows, `date +%F` elsewhere), because PHP's own date follows `date.timezone` (UTC when unset); without an answer it uses PHP's date and warns `W_DATE`. `--events <file>` writes the progress as NDJSON, the contract for the web page, the wizard and the skill: [docs/KIT-EVENTS.md](../docs/KIT-EVENTS.md). A failed or cancelled install keeps its folder with a `.kit-incomplete` marker; `--replace-failed` deletes such a folder first (never one without the marker). Exit codes: 0 done, 1 refused or failed, 130 cancelled. Composer runs through `symfony/process` (non-blocking wait, the whole process tree stopped on cancel); the vendor cache in `.cache/` is shared with the PowerShell installer.

## kit wizard

The terminal face. It does what the `kit ui` page does, in a terminal: start or open a plan, change modules and options, check, preview, save, and create the project with live progress. It only edits a plan object and calls the engine; every rule, code and message comes from the engine.

```
engine\bin\kit.bat wizard [--plan <file>] [--allow <dir>]... [--no-ansi]      Windows
engine/bin/kit wizard ...                                                     Mac, Linux
```

| Flag | What |
|---|---|
| `--plan <file>` | Open this plan file at the start (for example one written by the brd-to-plan skill). |
| `--allow <dir>` | Also allow plan files and project folders under this folder, even a hidden one (repeatable), as `kit ui --allow`. Any other folder that may hold a project works without it. |
| `--no-ansi` | No colours and no rewritten progress line (Symfony's own flag; also automatic when the output is not a terminal). |

`kit new` and plain `kit` do not start it (an agent or a script under a pseudo terminal would wait for an answer forever); the default face is P6. Without a terminal on stdin (a pipe, a file, CI) it prints `kit wizard needs a terminal. Use: kit new --plan <file>` and exits 2.

### How it works

- **Prompts:** Symfony QuestionHelper only (laravel/prompts refuses native Windows): numbered or lettered menus and typed answers, the same on Windows Terminal, the PowerShell console, Mac and Linux. No cursor movement except one progress line rewritten with `\r` when the output is decorated.
- **Engine calls** (`src/Wizard/EngineCalls.php`): the engine's own commands run in the same process into a buffer: `catalog --json`, `plan:check <temp> --json`, `new --plan <temp> --dry-run --json --destination <empty temp>`, and `new --plan <temp> --dry-run` for the printed block. The JSON is the same as the page's (`web/README.md`, `/api/check`, `/api/preview`). The temp plan (client text) is deleted after each call.
- **Open and save** use the page's rules (`web/server/PlanPaths.php`, read as it is): any folder that may hold a project (not a drive root, system folder, hidden folder or AppData; `--allow` opens a hidden one) and never the kit folder of a Composer install; `.json` only; no UNC path, stream, device name or 8.3 short name. Save writes the page's JSON layout (4-space indent, UTF-8 without BOM, Arabic and slashes unescaped, final newline), creates the file exclusively and overwrites only after the user says yes.
- **The install** runs as a child process exactly as `kit ui` runs it (`KitUi\Runs::kitNewCommand` and `Runs::launch`: no shell, its own process group on Windows, `setsid` elsewhere, stdin from the null device): `PHP_BINARY engine/bin/kit new --plan <run>/plan.json --destination <dir> --events <run>/events.ndjson [--replace-failed]`. The run folder is the one `kit ui` uses (`%LOCALAPPDATA%\Asas\runs\<run id>\`, `KIT_UI_RUNS` overrides) with the same files (`plan.json`, `run.json` with `"face": "wizard"`, `pid.json`, `events.ndjson` and its `.log` and `.cancel`, `stdout.txt`, `stderr.txt`, `exit.json`) and the same one-run lock (`active.lock`); there is no `request.json`, so `kit ui` never launches it again but shows it and can cancel it. A lock whose run is not live is replaced.
- **Ctrl+C** is caught (`sapi_windows_set_ctrl_handler` on Windows, pcntl SIGINT elsewhere when loaded). At a prompt: the wizard stops, writes nothing more and exits 130 (it says when the plan has unsaved changes). During the install: the first press writes the cancel file and says "Cancelling: waiting for the current step to stop"; the engine stops the step and writes `cancelled`; the wizard shows it and exits 130. A second press stops waiting at once: the wizard prints the run folder, log and target and exits 130; the install still ends by itself (cancelled), and `kit ui` or the next `kit wizard` shows it.
- **Console:** on Windows the console code page is set to UTF-8 (65001) at the start and put back at the end, so Arabic plan text is printed as UTF-8. Letters are shown in the order stored; joining and right-to-left order are up to the terminal (Windows Terminal joins them, the old console does not).

### Steps

0. **A live run first.** When the runs folder has a live run (from `kit ui` or another wizard), the wizard says so (project, target, state) and offers `[w]` watch it (step 7 on that run), `[c]` cancel it (writes the cancel file, then watches), `[q]` quit. Nothing else starts while a run is live.
1. **Start:** `[n]` a new plan: project name, client (default `Client`), preset (`standard` or `bare`, from the catalog); the plan gets `kitPlan: 1`, `source: "manual"`, empty `modules`, `without`, `options`, `assumptions`, `unmet` (as the page). `[o]` open a plan file: its full path (the open rules). A plan from a BRD (`source: "brd"`) is summed up when opened: BRD file, assumptions and custom-work counts, quote check done or not. Fields the wizard does not edit are kept as they are.
2. **The plan menu** (after every step it comes back here). A status line: project, client, preset, module count, the check result (`OK`, or `N errors, M warnings`), saved path or `not saved`. Choices: `[1]` modules, `[2]` options, `[3]` check, `[4]` preview, `[5]` save, `[6]` create, `[p]` project name, client and preset (fixes a plan the check refuses, like an unknown preset), `[q]` quit (asks first when there are unsaved changes). After every change the plan is checked again and the errors and warnings are printed.
3. **Modules:** every catalog module in two sections, "In the preset" and "Optional" (under topic headings from the catalog `group`, sorted by name; modules without a topic last under "Other"), numbered, each with its description and marks: `[x]` installed, `[+]` added because another module needs it (with which, from the check's `addedBy`), `[-]` left out of the preset, `[ ]` not chosen; `(legal)`, `(planned: not built)`; `needs: ...` from `depends`. Typing a number toggles it: an optional module goes in or out of `modules`, a preset module goes in or out of `without`; a reason is asked with a default (`Picked by the user in the terminal wizard`, `Left out by the user in the terminal wizard`). `i <number>` shows the module: what it covers (en and ar), depends, conflicts, options. Enter goes back.
4. **Options:** for each installed module (from the check), each option numbered: `id = value` with its question, choices, the default marked, `(legal)`, `(cannot change after the first deploy)` when it is not reversible. Typing a number lists the choices: the default removes the entry from `options`, another choice sets `{ value, reason }` (reason asked, default `Chosen by the user in the terminal wizard`). The payment gateway is the `payments.driver` option. `c` sets the country (the engine refuses one without data; only `sa` ships). **Client confirmed:** each legal key that applies (an installed legal module, a legal option off its default, or a key already in `acknowledged`) is listed with `[x]`/`[ ]`; `a <number>` adds or removes it in `acknowledged`. The wizard says plainly that the box means the client confirmed it in writing.
5. **Check:** `plan:check` errors (red) and warnings (yellow), each line as the engine gives it (`CODE  text. Fix: ...`), then `Plan OK` or `N errors`.
6. **Preview:** the `kit new --dry-run` block as printed (modules and why, left out, options, client must provide, assumptions, custom work, warnings), or the refusal lines.
7. **Save:** the path (default: the opened file, or `<current folder>\<project>.plan.json`); an existing file is overwritten only after a yes.
8. **Create:** only when the last check passed and the preview answered. Saves first when there are unsaved changes (step 7), then asks the destination folder (default: the last one, else the current folder; the page's folder rules: inside a root, may be a root itself, must exist, not a drive root), shows `<destination>\<project>` and asks to go on. Then the progress:
   - `start`: `Creating <project> in <target>`, the log path, `N steps`.
   - each step: `[i/n] <label>` when it starts; on done ` ok 3.2 s` or ` skipped`; while it runs, heartbeats rewrite the line (`[i/n] Composer install ... 45 s`) when decorated, otherwise one `still working, 30 s` line every 30 s.
   - `warn`: `warning CODE  message` in yellow.
   - no event for 30 s while the process lives: one line `No news from the install for 30 s; still waiting (Ctrl+C cancels)`.
   - **done:** `Project ready: <target>`, how to open it (`code "<target>"`, `cd "<target>"` then `claude`), the README path, and the first steps from `firstRun`, numbered. Exit 0.
   - **error:** the failed step, code and message; for `E_REFUSED` the engine's errors and warnings; the kept folder (`.kit-incomplete`) and the log path; the last 20 lines of the log. For a refusal that is not `E_TARGET_INCOMPLETE` it goes back to the plan menu; otherwise it offers `Try again (the unfinished folder is deleted first)`, which starts a new run with `--replace-failed`. Exit 1 when the user says no.
   - **cancelled:** the kept folder, then the same "Try again" offer. Exit 130 when the user says no.
   - **stopped without a final event** (the process ended): `The install stopped without saying why`, the last lines of `stdout.txt`, `stderr.txt` and the log, the folder; "Try again" as above. Exit 1.

### Files

| Path | What |
|---|---|
| `src/Command/WizardCommand.php` | `kit wizard`: the terminal check, code page, Ctrl+C, the live-run offer, the loop plan menu, create, progress, try again. |
| `src/Wizard/Io.php`, `Aborted.php`, `Interrupt.php` | Prompts and lines; the input ended; Ctrl+C counting. |
| `src/Wizard/EngineCalls.php` | The engine's commands in-process with `--json`. |
| `src/Wizard/PlanSession.php`, `PlanSteps.php` | The plan object and its edits (the page's "Page state" rules); steps 1 to 7 and the destination of step 8. |
| `src/Wizard/RunFolder.php`, `ProgressView.php` | The run folder, lock and launch (on `KitUi\Runs`), the live run found at start; the wait loop, the progress lines, Ctrl+C during the install and the final screens. |

Tests: `WizardCommandTest`, `WizardPlanStepsTest`, `WizardProgressTest` (CommandTester with scripted answers; a fake `kit new` that replays event fixtures for the progress, cancel, a child that dies, a second Ctrl+C, a live run found at start).

## kit add, remove, status, update, adopt

In a project that exists (run inside it, inside its `backend/`, or with `--project <dir>`).

- **`kit add <piece>...`** adds backend modules and pieces of any kind. It refuses before writing anything: no `kit.profile.json` or `kit.lock.json`, a dirty git tree, a piece already installed, a conflict (`E_CONFLICT`), a legal piece or option without `--acknowledge` (`E_ACK`), a bad option. Dependencies come with it. A module follows the steps of `the PowerShell module script` (files, links, composer, `dump-autoload`, Postman, env keys, test pins); another kind gets its `template` files and its `files/` folder, then every shared JSON file is rebuilt from all installed pieces. Placeholders are filled from the lock. Both records are updated, then one commit. `--skip-install` skips composer and Postman; `--events <file>` as `kit new` ([docs/KIT-EVENTS.md](../docs/KIT-EVENTS.md)). There is no `--dry-run`: a failed run says how to go back (`git reset --hard`, `git clean -fd`). A project made by `the PowerShell installer` has no lock and keeps `the PowerShell module script`.
- **`kit remove <piece>`**: not for backend modules. Refuses a piece marked `always` or one another installed piece or module needs. Deletes a file only when it still equals its hash in the lock; an edited file stays and is listed. One commit.
- **`kit status`**: reads only. Each installed module and piece with its version against the kit's (`current`, `behind`, `ahead`, `gone`), files edited or deleted since the kit wrote them, `.kit-new` files waiting, and ready pieces the project does not have.
- **`kit update [piece]`**: kinds `ai`, `docs`, `tool`, `mcp` only. Per file it compares the lock, the disk and the kit today: the disk equals the kit, nothing; the kit did not change it, a local edit stays; the disk equals the lock, replaced; all differ, the local file stays and the kit's goes beside it as `<file>.kit-new`. Shared JSON follows the same rule. The lock gets `lastUpdate`. One commit, none when nothing changed.
- **`kit adopt`**: for a project whose lock has no `files` (lock version 1); `status`, `update`, `remove` and `add` of a non-module piece stop with `E_LOCK_V1` until it runs. It records a base hash per file and sets lock version 2.

## BRD text and quote check

`kit brd:text` (Word, PDF through `pdftotext`, Markdown or a folder of Markdown; without `--out` it writes `<BRD name>.brd.txt` beside the BRD) and `kit plan:quotes` (same match rule and codes as `tools/check-quotes.ps1`; exit 0 stamps `quoteCheck`, `--no-stamp` only checks) replace `tools/brd-to-text.ps1`, `tools/docx-to-text.ps1` and `tools/check-quotes.ps1`. An entry for a piece that is not a backend module needs no quote. Reading a Word file needs the PHP extensions `zip` and `dom`; they are checked only when a .docx is read, with a plain message, so the engine still starts without them.

## kit mcp

The kit as a local MCP server over stdio, for an agent that cannot run a shell.

- Tools: `catalog`, `plan_check`, `preview`, `create` (starts a detached `kit new` in the runs folder of `kit ui` and the wizard, with the same lock and events), `run_status` (events since a `cursor`), `run_cancel`. The designed `add`, `status`, `brd_text` and `quote_check` are not built.
- Safety: only folders given with `--allow` (home and the kit folder are not added); the page's path rules, but only inside those folders (no "any folder" there); no tool reaches git; no tool writes a plan file; `create` refuses an inline plan that carries `acknowledged` (`E_ACK_INLINE`) and runs the command line's own check first (`E_ACK` and the rest).
- Protocol: the handshake of revisions `2025-11-25` and `2025-06-18`, and the per-request metadata of `2026-07-28`. stdout carries protocol messages only; logs go to stderr. `engine/bin/kit` sets `COLUMNS` and `LINES` for `mcp`, so Symfony does not read the server's stdin on Windows.
- A client entry: `{"mcpServers": {"asas": {"command": "php", "args": ["<kit>/engine/bin/kit", "mcp", "--allow", "<projects folder>"]}}}`. No real client was connected yet.

## kit install-skills, kit update-self

- **`kit install-skills`** copies `start-laravel-app` and `brd-to-plan` into `<CLAUDE_CONFIG_DIR>/skills`, else `<home>/.claude/skills` (`--target` to choose). It skips the kit's own skills folder. Twin of `the PowerShell skill installer`.
- **`kit update-self`** moves the kit folder to the newest version tag (`v1.2.3` shape), or `--to <tag>|main`. It refuses uncommitted changes to tracked files and a tag without `engine/bin/kit`; on `main` it fast-forwards. `--dry-run` uses `git ls-remote` and writes nothing. Never pushes.
- In the kit's own repository the installers write a `kit` command; a Composer install has `asas` instead.

## Changing dependencies

```
cd engine && composer update --no-dev --no-interaction     # then commit composer.lock and vendor/
```

`config.platform.php` is pinned to 8.3.0 so the lock file and vendor/ work on PHP 8.3 and newer.
