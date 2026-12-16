# Kit events (NDJSON progress of `asas new`)

The contract between the engine and every face that shows an install: the local web page, the terminal wizard and the `start-laravel-app` skill. The events are versioned (`v`); changes inside one version only add things.

## How to get events

`asas new ... --events <file>` appends one JSON object per line (UTF-8, `\n` after each line, flushed at once) to `<file>`. Stdout stays human text; once the install has started it ends with one summary line (`asas new: done <path>`, `asas new: failed <code> ...`, `asas new: cancelled ...`). A refusal prints the same lines as `asas new --dry-run` and no summary line. Two files sit next to the events file, never inside the project:

| File | What |
|---|---|
| `<file>.log` | the raw output of composer, artisan and git (secrets masked). Without `--events` that output goes to stdout. |
| `<file>.cancel` | a face creates it (any content) to ask for a cancel. |

Readers: ignore a last line with no `\n` yet (it is still being written), and ignore types and fields they do not know. Exactly one final event ends a run: `done`, `error` or `cancelled`.

## Fields

Every line: `v` (1), `run` (run id), `seq` (1, 2, 3... per run), `ts` (ISO 8601 UTC, `2026-12-13T09:15:02.481Z`), `type`, `step` (step id or null), `label`, `index` (1-based) and `total` (fixed for the run), `message` (one human sentence), `code` (error or warning code, or null).

| type | Extra fields | When |
|---|---|---|
| `start` | `pid`, `kit` {version, commit, tag, describe} (the same object as in `kit.lock.json`: `tag` the nearest tag, for example `v0.9.0`, `describe` the exact place, for example `v0.9.0-14-g5fed11b`; both null when the kit is not a git checkout), `project`, `target`, `log`, `steps` [{id, label}] | first line of an install |
| `step_start` | | a step begins |
| `heartbeat` | `elapsed` (seconds in the step) | every 5 s while a step runs; 3 missed (15 s silent) means the engine died |
| `step_done` | `status` (`ok` or `skipped`), `seconds` | a step ends; with `--skip-install` the composer, packages, keys and postman steps are `skipped` |
| `warn` | | a warning; the run goes on |
| `error` | `target`, `kept` (bool), `log`; for a refusal also `errors`, `warnings` | final: failed or refused |
| `cancelled` | `target`, `kept` | final: cancelled |
| `done` | `target`, `seconds`, `lock` (the `kit.lock.json` object), `firstRun` (list of strings: the numbered "First run" steps of the project's `.docs/getting-started.md`, markdown, without the leading `N. `; with the demo-data module one more step says where its demo password is), `readme` (full path of `.docs/getting-started.md`; the key keeps its old name), `audit` (`{ state, advisories, packages }`: the result of `composer audit --locked` on the backend after the install; `state` is `clean`, `found` or `unknown`, and `unknown` (no network, composer failed) is never to be shown as clean) | final: the project is ready |

Steps, in order: `template` (the template, minus the files of pieces that were not chosen), `module:<name>` (one per backend module, install order), `links`, `merge` (the JSON files several pieces share: `.claude/settings.json`), `placeholders`, `env`, `composer`, `packages`, `keys`, `postman`, `records` (kit.profile.json, kit.lock.json, kit.plan.json, CUSTOM-WORK.md), `handover`, `check` (leftover placeholders), `git`, `php` (is a real php on the PATH for the Claude hooks).

## Codes and exit codes

| Exit | Final event | Meaning |
|---|---|---|
| 0 | `done` | project ready |
| 1 | `error` with `step: null`, code `E_REFUSED` or `E_TARGET_INCOMPLETE` | a check refused the inputs; nothing was created (no `start` line) |
| 1 | `error` with the failing step | the install failed; the folder is kept |
| 130 | `cancelled` | cancelled; the folder is kept |

Error codes: `E_REFUSED` (same checks and messages as `asas new --dry-run`), `E_TARGET_INCOMPLETE` (the target is a kept, unfinished install), `E_STEP` (a step failed; `message` says what), `E_PROCESS` (composer, artisan or git exited non-zero; see the log), `E_INTERNAL` (a bug in the engine). Warning codes: the plan and option codes of `asas plan:check` (for example `W_PUSH_NO_DEVICES`), `W_POSTMAN` (collection not regenerated), `W_QUEUE` (modules need a queue worker), `W_NO_PHP` (Claude hooks will not run), `W_CACHE` (the shared vendor cache could not be saved; the project is fine), `W_DATE` (the local date could not be read from the system, so PHP's date was used for `{{DATE}}`, `createdAt` and `docs/current-status.md`; it can be a day off; sent at most once per run).

The creation date is today on this machine as the PowerShell installer of the first kit versions wrote it (`Get-Date`): the engine asks the system once per install (Windows PowerShell `Get-Date -Format yyyy-MM-dd`, elsewhere `date +%F`); `asas new --date YYYY-MM-DD` sets it (tests, repeatable runs). Event times (`ts`) stay UTC.

## Failure, cancel and what stays on disk

- The engine writes `.kit-incomplete` (JSON: run, started, events file) into the project folder when it creates it, keeps it out of git, and removes it just before `done`. After `error` or `cancelled` the half-made folder is kept as it is, with the marker, so you can look at it; the final event names it (`target`, `kept: true`).
- A new run on that folder is refused with `E_TARGET_INCOMPLETE`. `--replace-failed` deletes it first, only when the marker is there (links and junctions are removed without following them). A folder without the marker is never deleted: it is refused as `Target already exists`, as before.
- Cancel: the engine checks `<file>.cancel` between steps, every 250 ms while a process runs and during long copies; it stops the running process with its whole tree, then writes `cancelled`. Once the `git` step has started a cancel is ignored and the run ends with `done` (no half-written git index).
- A long silent step (composer: up to minutes on a cold cache): `heartbeat` events keep coming; the output itself is only in `<file>.log`, named in `start`.
- Secrets never appear in events; `APP_KEY`, `JWT_SECRET` values and key-like strings are masked in the log.

## `asas add`

`asas add ... --events <file>` writes the same events, files and final types to a project that exists (built 2026-12-13, not verified by a test run). The differences:

- `start`: the message is `Adding <names>`; `project` and `target` are the existing project; there is no `preset`.
- Steps, in order: `module:<name>` (one per new backend module), `piece:<name>` (one per new piece of another kind), `links` (with modules), `merge` (with pieces: the shared JSON files rebuilt from all installed pieces), `packages`, `postman`, `env` (with modules; `packages` and `postman` are `skipped` with `--skip-install`), `records`, `git`. A cancel is ignored once `git` has started.
- `done`: `target`, `seconds`, `added` [{name, kind, version}], `links` (new links between modules), `kitNew` (files kept as they were, with the kit's version beside them as `<file>.kit-new`), `next` (lines to show the user). No `lock`, `firstRun` or `readme`.
- A refusal is one `error` line (nothing was written). After `error` or `cancelled` the files stay in place, not committed, and the message says how to go back (`git reset --hard`, `git clean -fd`). There is no `.kit-incomplete` marker.

## Changes

- 2026-12-16 (beta 5 page), additions within `v` 1: `done` gains `audit` (`state`: `clean`, `found` or `unknown`; `advisories`; `packages`). The install runs `composer audit --locked --no-interaction` (30 s limit) at the end of the `packages` step and never fails because of it.
- 2026-12-13 (`asas add`), additions within `v` 1: the `asas add` run above; `Events::start` takes a `title` for the start message of a run that creates no project (`asas new` does not send it, so its events are unchanged).
- 2026-12-13 (everything is a piece), additions within `v` 1: a new step `merge` after `links`; the lock in `done` is `lockVersion` 2 and gains `workspace` and `pieces` (name, kind, version) while `modules` now lists backend modules only.
- 2026-12-13 (piece 46), additions within `v` 1 (readers ignore fields they do not know): `start.kit` and the lock's `kit` gain `tag` (now the nearest tag, before only an exact tag) and `describe`; `done` gains `firstRun` and `readme`; warning code `W_DATE`.
