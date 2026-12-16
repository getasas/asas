# kit ui: the plan-review page

> **Asas door (2026-12-15):** in a Composer install the program is `asas` (`asas ui`, or bare `asas` in a terminal) and every text the page and server print says so; in the kit's own folder it is `kit` / `php engine/bin/kit`. `kit ui` sets two variables for the server, `KIT_PROGRAM` and `KIT_UI_COMMAND` (the prefix that runs the program); `server/Program.php` reads them (fallback `kit` and `php engine/bin/kit`) and the session answer carries them as `program: { name, command }`. The kit folder is never a place to save to (in a Composer install it is `vendor/asas/asas`, replaced at every update): `createCommandCwd` is `null` there, the plan and project folders come from the home folder, and Claude Code starts in the **folder of the client document**, not in the kit folder (`Opener::claudeOnDocument`, `ClaudeLog::folder`). New calls: `doctor` (`doctor --json`; the page shows a panel first, above the steps, when a check is `warn` or `fail`, with what to do and Check again; nothing when all is well, `info` never counts), `skills` (`install-skills --check --json`) and `skills-install` (`install-skills --json`); the AI tab offers "Install the Claude Code skills" only when the doctor check `claude` says `Found:` and a skill is missing or old, and tells the person to restart Claude Code. Page text is English only (the page has no Arabic text outside catalog data). Written into a plan by the page: `Picked in the page`, `Left out in the page`, `Chosen in the page` (older plans with the old text open the same: the page only writes these, never compares them).

A local web page to open, review, change and save a plan file (`docs/PLAN-FILE.md`), for example one written by the brd-to-plan skill from a client's BRD. Every change is checked by the engine (`kit plan:check` and `kit new --dry-run --json`); the page has no module, option or conflict rules of its own.

It also creates the project: "Create project" saves the plan and runs the engine's real install (`kit new --events`, `docs/KIT-EVENTS.md`), and the page shows its progress step by step (see "Run API" below). The folder is checked on Project and again on Review (`dest-check`, below); a wrong folder shows beside the field and as a problem on Review, and the command to copy always holds the folder that was typed. The install keeps running when `kit ui` stops; a new `kit ui` finds it again. After saving, the page still shows the engine command (`asas new --plan <file> --destination <folder>` in a Composer install, `php "<kit>/engine/bin/kit" new ...` otherwise) for whoever wants to create the project from a terminal.

## Start

```
engine\bin\kit.bat ui                    Windows
engine/bin/kit ui                        Mac, Linux
```

It picks a free port on 127.0.0.1, makes a random token, starts the server and a watchdog, prints the link in a block of its own and opens the browser at it:

```
kit ui running on 127.0.0.1:<port>

Open this link in your browser:
    http://127.0.0.1:<port>/?t=<token>

Press Ctrl+C to stop.
```

The link is always printed, whether or not the browser opened. On Windows the browser is opened with `powershell -NoProfile -NonInteractive -Command "Start-Process $env:KIT_UI_URL"`, the link passed in the environment variable `KIT_UI_URL`, never in the command text (`rundll32 url.dll,FileProtocolHandler` lost the `?t=` token, so the page answered `E_TOKEN`); `rundll32` is used only when PowerShell cannot start. Mac: `open`, Linux: `xdg-open`.

While it runs, `kit ui` checks the runs folder every 200 ms and launches the installs the page asked for ("How a run is started" below). At start it prints a run that is still going.

Stop it with Ctrl+C: it stops the server; when an install is running it prints that the install goes on by itself, its cancel file and its log. When `kit ui` is killed instead (a hard kill, a crash), the watchdog stops the server within about 2 s; an install goes on in every case.

| Flag | What |
|---|---|
| `--port <n>` | Use this port instead of a free one. |
| `--no-open` | Do not open the browser; only print the link. |
| `--allow <dir>` | Also allow plan files and project folders under this folder, even a hidden one (repeatable). Any other folder that may hold a project works without it: not a drive root, system folder, hidden folder or AppData. |

### The watchdog and a stale server

`kit ui` starts `server/watchdog.php <server pid>` right after the server, with a pipe to its stdin. The watchdog blocks reading it: a `stop` line (written by `kit ui` before its normal stop) makes it exit quietly; the end of the pipe (`kit ui` is gone) makes it kill the server and its children (`taskkill /F /T` on Windows, `SIGTERM` then `SIGKILL` elsewhere). It never touches an install: `kit ui` starts those, not the server.

`kit ui` also writes `ui-<port>.json` (`kitUiPid`, `serverPid`, `port`, `started`) next to the runs folder (`%LOCALAPPDATA%\Asas\` on Windows) and deletes it when it stops. At start it reads these files: when a file's `kit ui` is gone and its server still answers on its port as a kit ui server (`GET /` without a cookie gives `403` with `E_TOKEN`), it kills that server; files of a gone `kit ui` are deleted.

| Flag | What |
|---|---|
| `--port <n>` | Use this port instead of a free one. |
| `--no-open` | Do not open the browser; only print the link. |
| `--allow <dir>` | Also allow opening and saving plan files under this folder, even a hidden one (repeatable). Any other folder that may hold a project works without it. |

## What the page does

Three guided steps, one screen at a time: **Project, Features, Review and create**, and a fourth, **Install**, only while an install is shown. Every check stays in the engine: the page shows `plan:check --json` (`problems`) and `new --dry-run --json` answers in plain words and never decides itself what is a problem.

1. **Project:** one row of tabs, **New plan** (the default), **Open a saved plan** (with the number of recent plans) and **From a client document, with AI** (lead, 2026-12-14: the page starts Claude Code; it does not stream it): pick the client document (a path, or Browse, which lists Word, PDF, Markdown and text files), press **Start Claude Code**: a new terminal opens in the document's folder running `claude "/brd-to-plan <document>"` (Windows; elsewhere, or without `claude`, the page shows the command to copy). The page then waits for the plan Claude writes next to the document, says "checking" while the file still changes, and opens it at Review by itself (not over an open plan with unsaved changes: then "Open it"). Stop waiting ends the watch; a reload picks it up again. "I already have the plan: open it" goes to Open. New plan: project name and client side by side, "Common features (16 app modules)" or "Empty, I pick every module", with or without the AI layer, and **Create it in** (the folder the project is made in, with "Creates <folder>/<name>"). Open: recent plans (one click opens; "Forget"), a path field, or "Choose a file". An install that is running shows a line back to it; old install records show a "Delete them" line only when there are any.
2. **Features:** one toolbar (App modules or AI and tools, All, On or Changed, the search, Open all topics), then one line per topic (the catalog's `group`: "5 of 7 on" and the names that are on), opened one at a time; a topic opens by itself with a filter or a problem in it. Each module row has its summary, marks (in the common set, needs the client's OK, added because another needs it), **Set up** and More. Set up opens the module's choices inside the row (the plain label, the question, the answers with the default marked, Back to default); they stay open while one is changed, has a problem or needs the client's OK, and "Fix it" opens the topic and the module it points to. Choices the plan sets for modules that are not installed are listed at the foot with Remove. Search covers name, summary, description and the needs in English and Arabic.
3. **Review and create** (an opened plan lands here): one status line, then "Creates <folder>/<name>" with Change (back to Create it in on Project) and where to save the plan, then the problems (hidden when there are none; plain words, what to do, the kit's own line small, "Fix it" goes to the step and the field), the project, modules, choices made, what the client must provide, "Your changes" (with Undo), custom work and assumptions (editable, right to left for Arabic), what will be installed (the full list folded). Two columns only when the step itself is 940 px wide or more. The plan bar's button is "Create project" here (blocked with errors, the reason shown under the folder). Counts always say app modules and workspace pieces apart.
4. **Install:** the progress, Cancel, and Done, failed, cancelled or lost with "Try again". It shows only while an install is shown (one is started, or picked from History).

**The sidebar** (at 720 px and wider: the steps down the left, History and the theme at its foot; below 720 px a top bar with a one-line step bar and a step select) shows each step's problem count, and a tick for a step you have been through. **The plan bar** (stuck to the foot of every step): Back, the plan in one line (name and counts; below 1100 px it opens **Your project** as a drawer), the state line (on its own line above the buttons below 1100 px), and the one main button with `Ctrl+Enter`. Next always moves on; only Create project is blocked. On Review and create `Ctrl+Enter` only moves the focus to "Create project" and says "Press Enter to create the project". **Your project** sits beside every step at 1100 px and wider: a live preview (the folder tree, the app modules, the AI and tools pieces) that fills in while you type on Project, then the check, your changes with Undo and Save. **History** (installs from this page) folds open in the sidebar. Light and dark follow the system, with a Theme switch (kept in this browser).

## Files

| Path | What |
|---|---|
| `index.html`, `app.js`, `app.css` | The page, built from `src/` and committed: no CDN, no outside fonts, works offline. A kit user needs PHP only. |
| `src/` | The page's source: Vue 3, TypeScript, `<script setup>`. `store/` holds the one reactive state `S` and every action (components never change the plan directly); `components/` the shell, the five steps (`steps/`, with their parts in `start/`, `modules/`, `options/`, `review/`, `create/`) and `shared/` parts; `styles/app.css` the global layer only (tokens, themes, base, buttons, fields, messages, marks). Every other style is in the `<style scoped>` block of its component. |
| `package.json`, `vite.config.ts`, `tsconfig.json`, `scripts/stamp.mjs` | The build: `vue-tsc`, then Vite into the same three files, then `build.json`. |
| `build.json`, `check-build.php` | A hash of the source; `php web/check-build.php` says whether the built page matches it (no Node needed). |
| `server/router.php` | The `php -S` router: every request passes the guard; serves the three page files and the API. |
| `server/Guard.php` | Token cookie, Host, loopback, Origin and header checks. |
| `server/PlanPaths.php` | Which files open and save may touch, and which folder a project may be created in. |
| `server/Engine.php` | Runs `engine/bin/kit ... --json` with `PHP_BINARY`, an argument array and a 20 s timeout; its output goes to temp files (Windows pipes cannot be read without blocking). |
| `server/Api.php` | The API calls below. |
| `server/Runs.php` | Run folders: the server side (run-start writes a request, state from the files, poll, log, cancel, the lock) and the `kit ui` side (take a request, launch `kit new`, `pid.json`, `exit.json`); the process checks. |
| `server/Recent.php` | The recent plans list (`recent.json`). |
| `server/RunCleanup.php` | Which old run folders may be deleted, and deleting them. |
| `server/Opener.php` | Opens a finished project (file manager, VS Code, a terminal, Claude Code) and starts Claude Code on a client document. |
| `server/NativePicker.php` | Shows the Windows Open window for both Browse buttons. |
| `server/ClaudeLog.php` | Finds Claude Code's session log for a `/brd-to-plan` run and reads its last steps, for the AI tab. |
| `server/watchdog.php` | Kills the server when `kit ui` dies without stopping it. |
| `../engine/src/Command/UiCommand.php` | `kit ui`: starts `php -S` with the router and the watchdog, opens the browser, launches the runs. |

The server calls the engine only through its command line and JSON output (`kit catalog --json`, `kit plan:check --json`, `kit new --dry-run --json`), so engine internals can change without breaking the page. The install itself is started by `kit ui`, never by the server: a child of `php -S` inherits its listening socket on Windows, so the port would stay taken until the install ended.

### Changing the page

Node 20 or newer is needed only to change the page. In `web/`: `npm install` once, then `npm run build` after every change (it type-checks, builds `index.html`, `app.js`, `app.css` and writes `build.json`); `npm run dev` rebuilds on save. Commit the source and the built files together; `php web/check-build.php` fails when they do not match. Keep the CSP rules: no inline script or style, no `v-html`, no `eval`; text goes through Vue's text binding. A style belongs in the component it styles; add to `src/styles/app.css` only what every step uses. Do not rename an id, class or `data-key` without checking the store's focus and "Fix it" code (`store/plan.ts`, `store/ui.ts`).

## Security

- `php -S` listens on 127.0.0.1 only. The token is 32 random hex characters, new for every `kit ui` run.
- The first load with `?t=<token>` sets the cookie `kit_ui_<port>` (HttpOnly, SameSite=Strict, Path=/) and redirects to `/`, so the token leaves the address bar. Every request, the page files included, needs that cookie.
- The `Host` header must be exactly `127.0.0.1:<port>` or `localhost:<port>` (stops DNS rebinding); the client address must be loopback.
- Every API call is a `POST` with `Content-Type: application/json` and the header `X-Kit-UI: 1`; an `Origin` header, when sent (on any request), must be `http://127.0.0.1:<port>` or `http://localhost:<port>`. No CORS headers are ever sent.
- Every response has `Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`, `Cache-Control: no-store`. The page shows plan text as text only (Vue text binding, never `v-html`); the built Vue code needs no `eval`.
- A request body over 1 MB is refused. Engine output over 4 MB is refused.
- Temp plan files (they hold client text) are written to a fresh folder under the system temp folder and deleted after every call.
- Runs: a run id must match `^\d{8}-\d{6}-[0-9a-f]{8}$` and name an existing run folder, so no call reads outside the runs folder. The run folder holds a copy of the plan (client text); it is not deleted, so the user can look at a failed run. Poll answers at most 256 KB, the log tail at most 200 lines and 64 KB, the printed output 4 KB of each file. The engine masks secrets in its log.
- The destination of a run may be any existing folder on the machine (lead, 2026-12-14; `forProjectFolder`), not only inside the allowed roots: never a drive or file system root, a system folder right under a root (Windows, Program Files, ProgramData, /etc, /usr and the like), a part starting with "." or "$", or AppData; no UNC, stream, device or 8.3 name. Plan files follow the same place rule (next section), so a plan can sit next to its project. The engine checks the rest (the name, a folder that exists, a kept unfinished install).
- `kit new` is started with an argument array (no shell on Windows), stdin from the null device, and `kit ui`'s environment; the server's token is not in it.

### Which files open and save may touch

Plan files and project folders share one rule (`PlanPaths`, lead 2026-12-16, after a Composer install refused a plan saved next to its project on another drive). The roots are the home folder, the kit folder (only in a git checkout) and each `--allow` folder: a folder inside a root is allowed, as before. A folder outside every root is allowed too when it may hold a project (the `forProjectFolder` rules: not a drive or file system root, not a system folder right under a root, no part starting with "." or "$", no AppData). A `--allow` folder stays the only way into a hidden folder. The kit's own folder in a Composer install is never a place for a plan or a project: Composer replaces it at every update (the server gets it as `KIT_UI_NEVER`; the message says why). `kit mcp` keeps the old rule on purpose: only its `--allow` folders, because an agent drives it. A path is refused (`E_PATH`) when:

- it is not absolute, or it does not end in `.json` (any case);
- it is a UNC path (`\\server\share`), holds `:` after the drive letter (a stream), or a part is a reserved device name (`CON`, `PRN`, `AUX`, `NUL`, `COM1`-`COM9`, `LPT1`-`LPT9`, with or without an extension) or has `~` followed by a digit (an 8.3 short name);
- after `realpath` (of the file for open, of its folder for save; the folder must exist) it is neither inside a root (compared without case on Windows) nor a folder that may hold a project, as above;
- inside a root, a part below it starts with `.` (for example `.ssh`, `.claude`) or is `AppData`; the file name does not start with `.`;
- a link (a junction or symlink) points to a refused place: the check is made on its target.

Save never overwrites unless the request has `"overwrite": true`; the page sends it only after the user confirms. Without it the file is created with an exclusive open (`x` mode), so a file that appears meanwhile is not overwritten.

## API contract

Base: `http://127.0.0.1:<port>`. Requests: `POST /api/<call>` with a JSON object body (`{}` when there is nothing to send). Responses: JSON, UTF-8.

A guard refusal has an HTTP status and `{ "ok": false, "error": { "code": "...", "message": "..." } }`:

| Status | Code | When |
|---|---|---|
| 403 | `E_TOKEN` | No cookie, wrong cookie, or a wrong `?t=` token |
| 403 | `E_HOST` | Host header missing or not allowed, or the client is not loopback |
| 403 | `E_ORIGIN` | Origin sent and not allowed, or the `X-Kit-UI` header is missing on a POST |
| 404 | `E_NOT_FOUND` | Unknown path or API call |
| 405 | `E_METHOD` | Not GET for a page file, not POST for an API call |
| 400 | `E_BODY` | Body not JSON, not an object, over 1 MB, or a wrong `Content-Type` |
| 500 | `E_SERVER` | An unexpected failure inside a call, or the router was started with `php -S` directly instead of `kit ui` |

**What the page does with a failed answer** (beta 5, after a tester saw "This session has ended" at step 34 of 35 while the install finished): one failed fetch or one `E_TOKEN` never ends the view. A network error shows "Connection lost, trying again" (a soft stop), the page asks `run-current` every 2 s (every 5 s after 20 s) until the server answers, then carries on and reruns the review; a running install keeps being polled. Only four `E_TOKEN` answers within six seconds end the session (a real second `kit ui` or a wrong link). The install itself never depends on the page.

A call that ran answers with status 200. When it could not do its job it answers `{ "ok": false, "error": { "code", "message" } }`, with these codes: `E_PATH` (path refused, see above), `E_FILE` (file missing on open, not a regular file, over 1 MB, or it could not be written), `E_EXISTS` (save target exists and `overwrite` is not `true`), `E_JSON` (the opened file is not a JSON object), `E_PLAN` (the `plan` field is missing or not an object), `E_ENGINE` (the engine did not answer with JSON, failed to start, or took over 20 s; `message` holds its error text).

Page files: `GET /` (index.html), `GET /app.js`, `GET /app.css`. `GET /?t=<token>` with the right token sets the cookie and answers `303` to `/`. Nothing else is served.

### POST /api/session

Body `{}`. What the page needs to know about this run.

```json
{ "ok": true, "kitRoot": "D:\\...\\asas", "home": "C:\\Users\\me", "roots": ["C:\\Users\\me", "D:\\...\\asas"],
  "os": "windows", "createCommand": "php engine\\bin\\kit new --plan \"{file}\" --destination \"{dest}\"", "createCommandCwd": "D:\\...\\asas",
  "defaults": { "destination": "C:\\Users\\me\\Projects", "planFolder": "C:\\Users\\me\\Documents" } }
```

`defaults` are suggestions the page fills in; either may be `null`. `destination` is the first existing folder of `home\Projects`, `home\projects`, `home\source\repos`, `home` that the destination rules allow; `planFolder` is `home\Documents`, else `home`, where a plan may be saved. The server only looks: it never creates a folder, and saving or creating still goes through the same checks (an existing file still asks first).

`os` is `windows`, `mac` or `linux`. `createCommand` is run in `createCommandCwd` (`null` in a Composer install or when the program is known: any folder; else the kit folder). `program` is `{ name, command }`. It has `{file}` for the saved plan path and `{dest}` for the folder the project is made in; save fills both in (`{dest}` is `defaults.destination`, else the home folder). On Mac and Linux the path uses `/`.

### POST /api/catalog

Body `{}`. The output of `kit catalog --json`, unchanged, under `catalog`:

```json
{ "ok": true, "catalog": { "kitVersion": "0.1.0", "presets": { "bare": [], "standard": ["identity", "..."] },
  "modules": [ { "name", "status": "ready|planned", "group", "legal", "description", "covers": { "en": [], "ar": [] },
                 "depends": [], "conflicts": [], "integrations": [],
                 "options": [ { "id": "module.key", "question", "choices": [], "default", "structural", "reversible", "legal" } ] } ] } }
```

### POST /api/check

Body `{ "plan": { ...plan object... } }`. Writes the plan to a temp file and runs `kit plan:check <file> --json`:

```json
{ "ok": true, "check": { "ok": false, "errors": ["E_OPTION  ...Fix: ..."], "warnings": ["W_... ..."],
  "presetModules": [], "modules": [], "addedBy": { "ledger": "payments" }, "options": { "id": "value" }, "env": { "KEY": "value" }, "country": "sa" } }
```

The outer `ok` says the call ran; `check.ok` says the plan passes. Each error and warning line starts with its code, two spaces, then the text (`CODE  what. Fix: what to do`).

`check.problems` lists the same lines (errors first, then warnings, one entry per line) with the plan field each is about, so the page can place it:

```json
{ "code": "E_REASON", "level": "error", "field": "modules", "key": "bookings",
  "text": "modules entry 'bookings' has no reason", "fix": "add a reason quoting the BRD or the user" }
```

`field` is the top-level plan field (`project`, `client`, `preset`, `source`, `country`, `kitPlan`, `modules`, `without`, `options`, `acknowledged`, `unmet`, `brdText`, `assumptions`), or `null` for the whole file (`E_PLAN_JSON`). `key` is the module name, option id, acknowledged key or unmet index (as text), the field name for a one-value field, or `null`. `fix` is `""` when the line has no Fix part. When the counts do not match the lines (an older engine), the page shows the lines with no place.

### POST /api/preview

Body `{ "plan": { ... } }`. Runs `kit new --plan <temp file> --dry-run --json --destination <empty temp folder>`:

```json
{ "ok": true, "preview": { "ok": true, "project", "client", "preset", "country",
  "modules": [ { "name", "version", "type", "source": "plan|added|preset|chosen", "reason" } ],
  "leftOut": [ { "name", "reason" } ], "options": [ { "id", "value", "source": "plan|chosen|default", "reason" } ],
  "env": { "KEY": "value" }, "clientMustProvide": [ { "module", "text" } ], "assumptions": [], "customWork": [ { "need", "quote", "planned" } ],
  "warnings": [], "errors": [] } }
```

A refused plan gives `"preview": { "ok": false, "errors": [], "warnings": [] }`. The temp paths (`dryRun`, `destination`, `target`, `plan`) are removed from the answer.

### POST /api/review

Body `{ "plan": { ... } }`. The page's main call after every change: `check`, then `preview` only when `check.ok` is true (otherwise `preview` is `null`). Both run in one engine process, the hidden `kit ui:review <temp file> --destination <empty temp folder>`, which prints `{ "check": ..., "preview": ... }` with each part the same JSON as the two commands alone; the answer is the same as `/api/check` then `/api/preview`.

```json
{ "ok": true, "check": { ... as /api/check ... }, "preview": { ... as /api/preview ... } }
```

### POST /api/dest-check

Body `{ "destination": "<folder>", "project": "<name>", "deep": false, "plan": { ... } }`. The page calls it on Project (after a short pause when the folder or name changes) and again on Review with `deep: true` and the plan. It creates nothing (a probe file is made and removed). Answers `{ "ok": true, "folder", "target", "problems": [ { "code", "text", "fix" } ] }`; no problems means the install may start. Codes: `E_DEST` (no folder, the folder does not exist, the destination rules refuse it, or it cannot be written to), `E_DEST_TAKEN` (`<folder>/<name>` exists and is not an unfinished install), `E_DEST_DEEP` (with `deep`: the engine's dry run says the path is too deep for Windows). The folder must exist when the install starts: the engine does not make it. A missing folder whose parent exists (one new level, not a drive root, no hidden name) comes with `"canMake": true`, and the page then offers the button "Create this folder". `run-start` refuses an unwritable folder the same way (`E_PATH`).

### POST /api/dest-make

Body `{ "destination": "<folder>" }`. Makes the one missing folder of "Create it in", only when the person presses the button. The parent must exist and pass the destination rules, the new name may not be hidden or hold a character Windows refuses, and the new folder must pass the rules itself (else it is removed again). One new folder directly under a Windows drive root (`C:\work`) is allowed too, never the drive itself and never a system name (`Windows`, `Program Files`, `ProgramData`, `$Recycle.Bin` and the other names in `PlanPaths::SYSTEM`). Answers `{ "ok": true, "folder" }` or `E_PATH`.

### POST /api/open

Body `{ "path": "C:\\Users\\me\\clients\\acme\\plan.json" }`. Reads the file (UTF-8, a BOM is ignored):

```json
{ "ok": true, "path": "C:\\Users\\me\\clients\\acme\\plan.json", "plan": { ...the JSON object as in the file... } }
```

`path` is the resolved full path. Errors: `E_PATH`, `E_FILE`, `E_JSON`.

### POST /api/save

Body `{ "path": "...\\plan.json", "plan": { ... }, "overwrite": false }`. Writes the plan as pretty UTF-8 JSON (no BOM, Arabic and slashes unescaped, 4-space indent, final newline):

```json
{ "ok": true, "path": "C:\\...\\plan.json", "command": "php engine\\bin\\kit new --plan \"C:\\...\\plan.json\" --destination \"C:\\Users\\me\\Projects\"" }
```

Errors: `E_PATH`, `E_EXISTS` (ask the user, then send again with `"overwrite": true`), `E_PLAN`.

## Recent plans and old run folders (piece 49)

### POST /api/recent

Body `{}`. Answers `{ "ok": true, "items": [ { "path", "project", "client", "openedAt" } ] }`, newest first, at most 10. The list is `recent.json` next to the runs folder (`%LOCALAPPDATA%\Asas\recent.json`, or the parent of `KIT_UI_RUNS`), `{path, openedAt}` per entry, written atomically (temp file and rename); a broken file reads as empty. A plan path is added by `open`, `save` and `run-start` (after they succeed). Each answer re-checks every path with the open rules and the 1 MB limit and reads only `project` and `client` from the file; entries that fail are left out of the answer but stay in the file (a drive that is away comes back later).

### POST /api/recent-forget

Body `{ "path": "..." }` (the path as `recent` gave it). Removes it from the list and answers as `recent`. An empty path gives `E_PATH`.

### POST /api/runs-list

Body `{}`. Answers `{ "ok": true, "items": [ ... ] }`: a summary of each install (the same shape as `last` in `run-current`), newest first, at most 30. Run folders that cannot be read are left out. The page lists them under History in the rail, by project name; a row opens the run.

### POST /api/folders

Body `{}` or `{ "path": "..." }`, with `"docs": true` for the document picker of the AI tab (then also `files`: the documents `ai-start` accepts in that folder, by name, at most 400). The folder picker beside "Create it in" (Browse), one level at a time over the whole machine, reading only. With no path it answers home (when it is usable) and every drive (`C:\`, `D:\`...; `/` on Mac and Linux): `{ "ok": true, "path": null, "parent": null, "usable": false, "folders": [ { "name", "path" } ], "more": false }`. With a path, the folder must be a drive or file system root or pass the run destination rules (`forProjectFolder`); the answer gives its real path, its subfolders that pass those rules (natural name order, at most 400, `more` true when there were more), `parent` (null at a root; the page then offers "This computer") and `usable`, false at a root (a drive can be opened, not used). A path that fails gives `E_PATH`.

### POST /api/pick

Body `{ "kind": "folder" | "doc", "start": "<folder>" }`. Both Browse buttons on Windows (lead, 2026-12-14): a browser's own file dialog gives the page no full path, so the server shows the Windows Open window itself (`NativePicker.php`: Windows PowerShell, `-STA`, an encoded command with the modern `IFileOpenDialog`, folders with `FOS_PICKFOLDERS`, owned by an invisible top-most window; kind and start folder go in environment variables). The request waits until the window is closed (the first one takes a few seconds: PowerShell compiles the dialog code), and php -S answers nothing else meanwhile. Answers `{ "ok": true, "path": null }` when cancelled, else the path checked as run-start checks a folder (`forProjectFolder`) or as ai-start checks a document (`forDocument`), with `E_PATH` or `E_FILE` when it fails. `E_PICK` (not Windows, no PowerShell, the window could not be shown) makes the page use its own picker (`folders`). `session` answers `nativePick` true when the window can be used.

### POST /api/ai-start

Body `{ "doc": "<full path>", "launch": true }`. The client document must pass `PlanPaths::forDocument`: an existing `.docx`, `.pdf`, `.md`, `.markdown` or `.txt` file (what `kit brd:text` reads), no double quote or control character in its path, its folder passing the run destination rules (`forProjectFolder`); else `E_PATH` or `E_FILE`. The server notes the `*.plan.json` files already in the document's folder and their times in `ai/watch.json` beside the runs folder, then, unless `launch` is false, starts Claude Code (`Opener::claudeOnDocument`, Windows only): it writes `ai/brd-to-plan.cmd` (UTF-8 code page, `cd` to the kit, `claude "/brd-to-plan <doc>"`, `%` doubled) and runs it with `wt -d . cmd /k <file>` (else `cmd /c start`), so no shell reads the path from our own command line. Answers `{ "ok": true, "doc", "folder", "command", "cwd", "launched" }`; when it could not start Claude, `launched` is false and `reason` says why. The watch is on either way.

### POST /api/ai-watch

Body `{}`, or `{ "stop": true }` to end the watch (answers `idle`). Answers `{ "ok": true, "state" }`, with `doc`, `folder`, `since`, `now`, `command` and `launched` while a watch is on. `state`: `idle` (no watch), `waiting` (no new or changed `*.plan.json` in the document's folder yet), `writing` (found, with `path` and `changed`, but it changed less than 12 s ago or is not valid JSON yet: Claude checks and fixes the plan after its first write) or `ready` (with `plan` and `inRoots`, whether `open` accepts its path; when not, the page opens it like Choose a file, so saving asks for a path). A ready plan whose path is allowed joins the recent plans. The page asks every 2 s.

While a watch is on, `claude` mirrors what Claude Code is doing (lead, 2026-12-14; `ClaudeLog.php`, reading only): the server finds Claude Code's own session log for the kit folder (`~/.claude/projects/<kit path with every other character as "-">/*.jsonl`, or under `CLAUDE_CONFIG_DIR`), the newest one changed since the watch began (or up to 30 minutes before) whose first user line is `/brd-to-plan` on this document, and keeps its name in `ai/watch.json`. From the last 512 KB of that log it answers `{ "steps": [ { "kind": "say" | "tool" | "ask", "text" } ], "asking", "idle" }`: the last 30 steps (Claude's words cut to 400 characters; a tool as one plain line such as "Read <file>", "Ran: <its description>", "Wrote <file>"; a question to the user as `ask`), `asking` while a question waits for an answer, `idle` when Claude ended its turn and waits in its window. Helper agents' lines are skipped. No log found: `claude` is null and the page shows only the state line. The answers are typed in the Claude Code window; the page never writes to Claude.

### POST /api/run-open

Body `{ "run": "<run id>", "with": "folder" | "vscode" | "terminal" | "claude" }`. Opens the project folder of a run whose state is `done` (any other state: `E_OPEN`) on this machine, without waiting for the program (`Opener.php`): `folder` in the file manager (explorer, open, xdg-open), `vscode` with VS Code (`Code.exe` beside `code.cmd` on Windows, else `code`), `terminal` a terminal whose working folder is the project (Windows Terminal `wt -d .`, else `cmd`; Terminal on Mac; `x-terminal-emulator` on Linux), `claude` the same terminal running `claude` (Windows only for now). Every program gets an argument array and no shell reads the path. Answers `{ "ok": true, "opened", "target" }`; a program that is not found gives `E_OPEN` with what to do instead. The done screen shows these as buttons ("Open it"); the copyable commands stay under "Or run it yourself".

### POST /api/runs-old

Body `{}`. Answers `{ "ok": true, "count", "bytes", "days": 30 }`: the run folders that `runs-clean` would delete now. The page shows a line on Start only when `count` is above 0.

### POST /api/runs-clean

Body `{}`. Works the list out again on the server and deletes those folders; answers `{ "ok": true, "deleted", "bytes", "kept" }`. A run folder is deleted only when all hold: created over 30 days ago (`run.json`, else the run id); finished (`exit.json` or a final event); not live and not named by `active.lock`; not the newest run; none of its target folders holds `.kit-incomplete` (a failed install's evidence is kept); its real path is inside the runs folder. Links inside are removed, never followed.

## Run API (create a project, piece 46)

The page creates a project with the engine's real install (`kit new --events`, spec in `docs/KIT-EVENTS.md`) and shows its progress. `php -S` answers one request at a time, so every run call returns at once: the install itself runs in its own process, started by `kit ui` (not by the server).

### How a run is started

1. The page saves the plan (`/api/save`), then calls `run-start` with the saved path and a destination folder.
2. The server checks both paths, makes a run folder, copies the plan into it as `plan.json`, writes `request.json` (to a temp name, then renamed), takes the lock and answers with the run id.
3. The `kit ui` loop (every 200 ms) looks for `request.json` in the run folders and takes it by renaming it to `launch.json` (only one `kit ui` wins). A request older than 30 s is not launched (the run becomes `lost`). It runs `PHP_BINARY <kit>/engine/bin/kit new --plan <run>/plan.json --destination <dir> --events <run>/events.ndjson [--replace-failed]` with `proc_open`: an argument array, `bypass_shell` and `create_process_group` on Windows, `setsid` in front when it exists on Mac and Linux (without it, `/bin/sh -c 'trap "" INT HUP; exec "$@"'`, so Ctrl+C and a closed terminal do not reach it; same pid), stdin from the null device, stdout to `<run>/stdout.txt` and stderr to `<run>/stderr.txt`, the kit folder as working folder, `kit ui`'s environment (so `composer` is found). It writes `pid.json` `{ "pid": 1234, "launched": "2026-12-13T09:15:02Z" }` and, while it still runs, `exit.json` `{ "code": 0 }` when the process ends.
4. The install keeps running when `kit ui` stops (Ctrl+C, a hard kill, a closed terminal). On Ctrl+C `kit ui` prints that it goes on, the cancel file and the log. A new `kit ui` finds it again (`run-current`).

### Run folders

`%LOCALAPPDATA%\Asas\runs\<run id>\` on Windows; `$XDG_STATE_HOME/asas/runs/<run id>/` or `~/.local/state/asas/runs/<run id>/` elsewhere. `KIT_UI_RUNS` overrides the folder (tests). The run id is `YYYYMMDD-HHMMSS-` plus 8 hex characters; a run id that does not match `^\d{8}-\d{6}-[0-9a-f]{8}$` is refused (`E_RUN`). Files: `plan.json`, `request.json` or `launch.json`, `pid.json`, `events.ndjson`, `events.ndjson.log`, `events.ndjson.cancel` (cancel asked), `stdout.txt`, `stderr.txt`, `exit.json`, `run.json` (`{ run, plan (the saved path), destination, target, replaceFailed, created }`). One run at a time: `runs/active.lock` holds the live run id (created with an exclusive open); a lock whose run is no longer live is replaced.

### Run states

The server works the state out from the files on every call (it keeps no memory between requests):

| State | When |
|---|---|
| `starting` | `request.json` or `launch.json` and no event yet. After 30 s with no event and no live process: `lost`. |
| `running` | events and no final event |
| `cancelling` | the cancel file exists and no final event yet |
| `done`, `error`, `cancelled` | the final event of that type |
| `lost` | no final event, no event for 15 s (three missed heartbeats) and the process in `pid.json` is gone; or, at once, `exit.json` exists (the process ended without a final event) |

### POST /api/run-start

Body `{ "path": "C:\\...\\plan.json", "destination": "C:\\Users\\me\\Projects", "replaceFailed": false }`. `path` is the saved plan file (the open rules); `destination` is the folder the project folder is made in (it must exist; any folder on the machine but a drive root, a system folder, a hidden, "$" or `AppData` part, no UNC, stream or device name). The engine checks the rest (the name, a target that exists, a kept unfinished install). When the page reads a plan (`open`, `ai-watch` ready), `brdFile` and `brdText` named relative to the plan become full paths (when the file is there), so the plan can be saved in any folder and the install still copies the client's document and its text into the project's `.docs/private/brd/`.

```json
{ "ok": true, "run": "20261213-091502-1a2b3c4d", "state": "starting", "target": "C:\\Users\\me\\Projects\\client-app", "runDir": "C:\\Users\\me\\AppData\\Local\\Asas\\runs\\20261213-091502-1a2b3c4d" }
```

`target` is the destination plus the plan's `project` (shown at once; the engine's `start` event has the final one). Errors: `E_PATH`, `E_FILE`, `E_JSON`, `E_PLAN`, `E_RUNNING` (a run is live: `error.run` holds its id; the page reattaches to it). "Try again" after a failure is `run-start` with `"replaceFailed": true` (the engine deletes the kept folder only when its `.kit-incomplete` marker is there).

### POST /api/run-current

Body `{}`. The live run (any state but final and lost), and the most recent run:

```json
{ "ok": true, "live": { "run": "...", "state": "running", "target": "...", "project": "client-app", "created": "2026-12-13T09:15:02Z",
            "plan": "C:\\...\\plan.json", "destination": "C:\\Users\\me\\Projects", "replaceFailed": false },
  "last": { ...same fields... } }
```

`live` and `last` are `null` when there is none. The page calls it on load and reattaches to `live`. `plan` (the saved plan path), `destination` and `replaceFailed` come from `run.json`, so the page can offer "Try again" after a reattach.

### POST /api/run-poll

Body `{ "run": "...", "offset": 0 }`. Reads `events.ndjson` from the byte `offset` (only whole lines, at most 256 KB a call):

```json
{ "ok": true, "run": "...", "state": "running", "offset": 4182, "events": [ { ...event objects exactly as the engine wrote them... } ],
  "target": "...", "log": "...\\events.ndjson.log", "cancelFile": "...\\events.ndjson.cancel", "runDir": "...",
  "open": null, "stdout": null }
```

The page polls about once a second while the state is not final and keeps `offset`. While more lines wait than one answer holds, the state stays `running` (or `cancelling`) until the last line is sent, so the page never stops before the final event. When the state is `done`, `open` is `{ "vscode": "code \"<target>\"", "claude": "cd \"<target>\"; claude" }` (on Mac and Linux: `cd '<target>' && claude`). When the state is `error` or `lost`, `stdout` holds the last 4 KB of `stdout.txt` and `stderr.txt` (what the engine printed before it could write events). Errors: `E_RUN` (bad or unknown run id).

### POST /api/run-log

Body `{ "run": "..." }`. The end of the raw log (`events.ndjson.log`, already masked by the engine): at most the last 200 lines and 64 KB.

```json
{ "ok": true, "run": "...", "text": "...", "size": 123456, "path": "...\\events.ndjson.log" }
```

### POST /api/run-cancel

Body `{ "run": "..." }`. Writes the cancel file (the engine checks it between steps and every 250 ms while a process runs; once the `git` step started it ends with `done`). Answers `{ "ok": true, "run": "...", "state": "cancelling" }`, or the final state when the run already ended.

### What the page shows

- **Create** (step 5): a destination folder field and "Create project". Blocked (with why) while the last check has errors or the preview did not answer. The page saves the plan first (to its file; a new path asks as Save does), then calls `run-start`.
- **Progress:** the steps from the `start` event, each pending, running (with seconds from the heartbeats: "still working, 45 s"), ok, skipped or failed, with its seconds; "step i of n"; warnings (`warn` events); "Show log" (polls `run-log` every 3 s while open); "Cancel" (asks first). The page title shows the state (for a background tab).
- **Done:** the project folder with "Copy folder path", how to open it (`open`, with Copy), the first steps from the `done` event (`firstRun`), "Start another plan", and "Back to the plan".
- **Failed** (`error`): the step, the code and the message; for `E_REFUSED` the `errors` and `warnings`; the folder kept with its `.kit-incomplete` marker (`kept`); the log path; "Try again" (`run-start` with `replaceFailed: true`).
- **Cancelled:** the folder kept with its marker, "Try again" as above.
- **Lost:** the engine stopped without a final event: the log path, the folder, "Try again".
- **Server gone** (a poll fails with a network error or `E_TOKEN`): "kit ui stopped. The install goes on by itself; its log is <log>, the folder <target>. Run kit ui again to see it."

## Page state (how the page builds the plan)

The page keeps one plan object, sends it whole to `/api/review` after each change (debounced about 300 ms; an answer older than the latest request is dropped) and saves the same object. Fields the page does not edit (`brdFile`, `brdText`, `quoteCheck`, `unverified`, unknown fields) are kept as they are. Editing:

- **Pick a module that is not in the preset:** add `{ name, reason }` to `modules` (the reason is asked; default "Picked in the page"). Unpick: remove it from `modules`.
- **Leave out a preset module:** add `{ name, reason }` to `without`. Put it back: remove it from `without`.
- **Option:** choosing the default removes the entry from `options`; another choice sets `{ value, reason }`.
- **Client confirmed (legal):** adds or removes the module name or option id in `acknowledged`.
- **Preset change:** sets `preset`; `modules` and `without` stay, the check shows what no longer fits.
- Modules shown as installed, added by a dependency, or refused come from the last `check`/`preview` answer, never from the page's own rules. A module the plan leaves out shows unticked even while the check still lists it (the check then says why it cannot be left out).
- Whether something is a problem, and where it belongs, is always the engine's answer (`check.problems`); the page's plain words per code are wording only.

## Tests

```
cd engine && php dev/vendor/phpunit/phpunit/phpunit -c phpunit.xml --filter Ui
```

`UiGuardTest` (token, Host, loopback, Origin, header, body), `UiPlanPathsTest` (roots, any other folder that may hold a project, the refused places, a junction to one, Windows traps, the destination folder), `UiApiTest` (every call through the same request path the router uses, with the real engine; run-start refusals, `E_RUNNING`, the run calls), `UiRunsTest` (every run state from fixture event files, offset reading with a half-written line, the 256 KB cap, the log cap, cancel, the lock and its replacement, run id checks, taking a request once and not when stale, launching with a fake kit and `pid.json`/`exit.json`), `UiRecentTest` (the list, its limit, a broken file, forget, re-checking paths), `UiRunCleanupTest` (each keep rule: age, unfinished, live, locked, newest, `.kit-incomplete` at the target, a link inside), `UiCommandTest` (port, URL, environment, browser command per system, the link block, stale servers, the watchdog with a stand-in server, a real start of `kit ui`, and on Windows a hard kill of `kit ui` alone: the watchdog stops the server and frees the port). None of them runs a real install; that is checked by hand (a real `kit new` takes minutes).

## What comes next

- AI: the page hands off to Claude Code: the AI card shows the brd-to-plan command and then opens the plan Claude wrote. The stub (`AI_STUB`) and the AI screens of piece 49 are gone; piece 50 (a `claude -p` run inside the page) is replaced by this handoff.
- A closed terminal window on Windows may stop a running install with it (it shares the console); not tested. The next `kit ui` then shows the run as lost and the folder keeps `.kit-incomplete`.
- The catalog answer is decoded as PHP arrays, so an empty `choiceLabels` reaches the page as `[]`; the page reads it as an empty map.
