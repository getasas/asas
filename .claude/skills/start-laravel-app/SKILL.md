---
name: start-laravel-app
description: "Create a new ready-to-work Laravel API project from Asas, from an approved plan file or from a few questions, or add a kit module to a project that already exists. Use when the user says 'let's start a Laravel app', 'new project', 'start a new Laravel project', 'create a project for <client>', 'install this plan', 'add the <module> module', or asks to set up a fresh backend. It runs the kit command (`new`, or `add` for a module): backend installed, modules, the chosen workspace (AI rules, skills and hooks, docs, git delivery, CI, deploy), and a git repo all in place. It installs; it does not read a BRD (brd-to-plan does that)."
---

# Start a Laravel app

The kit makes the project with one command. This skill picks the path, runs the command, shows its output and reports. It never re-implements the command and never edits a generated project by hand to make something pass.

## The kit command and the kit folder

Find them once, then say "`<kit>`" for the command and "the kit folder" for its folder:

1. The current folder has `engine/bin/kit`: this is the kit's own repository. `<kit>` is `php engine/bin/kit`; the kit folder is the current folder.
2. Else `asas --version` works: `<kit>` is `asas`; the kit folder is what `asas path` prints.
3. Else `kit --version` works: `<kit>` is `kit`; the kit folder is what `kit path` prints.
4. None works: tell the user to install it with `composer global config repositories.asas vcs https://github.com/getasas/asas` and then `composer global require "asas/asas:~1.0@beta"`, then run `asas doctor` (it says what else is missing: PHP 8.3 or newer, extensions, Composer, git), and stop.

Every path below with no folder in front (`catalog.index.json`, `profiles/...`, `docs/...`, `modules-optional/...`) is inside the kit folder: read it by its full path. Run `<kit>` from any folder. Never create a project or save a plan inside the kit folder: with Composer it lies in `vendor/` and is replaced at every update.

If something fails to start (PHP too old, a missing extension, no Composer or git), run `<kit> doctor` and show its answer: each line says how to fix it.

## What the kit offers (read the catalog, do not guess)

- `catalog.index.json` lists every piece a project can get. Each entry has a `kind`: `module` (a backend module) or `ai`, `docs`, `tool`, `mcp` (the workspace: what the project gets beside the backend). It also has the status (`ready` or `planned`), what it covers (Arabic and English, modules only), `depends`, `conflicts`, `legal`, and its options with their choices or text pattern and defaults. Read it before you name a piece or an option.
- Display-only fields for the kit's faces: `group` (the topic), `summary` (one line in user words), option `label` and `choiceLabels`. Match BRD text with `covers` and `description` of modules, not these.
- **Backend presets** in `profiles/`: `standard` (the usual set: identity, admin, geo levels, notifications, categories, addresses and others; the file lists them) and `bare` (the Laravel shell only). Every other module is added on request; what a chosen piece needs is added automatically.
- **Workspaces** in `profiles/workspace/`: `full` (the default: AI rules, skills, agents and hooks for Claude Code, plus docs, git delivery, CI and deploy) and `none` (the same without the AI layer: no `.claude/`). One piece is left out with `--without <piece>`; a piece that needs it goes with it (the command says so).
- Every choice a project can differ on is an option with a default, written as `piece.key` (for example `identity.signin`, `payments.driver`, `git-core.production-branch`). Defaults apply if you give nothing.

## Path A: the user has a plan file (the normal path)

A plan file (format: `docs/PLAN-FILE.md`) comes from the `brd-to-plan` skill, which reads the BRD or asks questions, writes the plan and checks it. It holds the project name, client, preset, workspace, country, modules, options, `acknowledged`, assumptions and `unmet` (custom work). Install only after the user has seen the plan and said yes.

1. **Preview:** `<kit> new --plan "<plan file>" --dry-run`. Show the summary as printed: modules and why, the workspace and its pieces, left out, options, what the client must provide, assumptions, custom work, warnings. Nothing is created.
2. **If it prints errors** (codes `E_...`, each with a "Fix:" hint), show them and stop. Do not edit the plan to make it pass without telling the user what you changed and why. `E_ACK` means a legal item the client has not confirmed: the user asks the client, then the key goes into the plan's `acknowledged` list. Never add an `acknowledged` key yourself.
3. **Install after yes:** `<kit> new --plan "<plan file>" --destination "<parent folder>"`. Ask the user for the parent folder; the default is the folder the user is working in, never the kit folder. The project is made at `<parent folder>/<project>`, which must not exist. The command refuses `--name`, `--client`, `--module`, `--without`, `--gateway`, `--option`, `--preset`, `--workspace` and `--country` together with `--plan`: the plan decides them.
4. The project then holds `.docs/kit/kit.plan.json` and `.docs/CUSTOM-WORK.md` (needs no module covers, and the assumptions to confirm with the client).
5. **Demo data (one yes or no question, with the preview):** if the plan has no `demo-data` module, ask the user once: "Add demo data to try the app at once (local only, removable with `demo:purge`)?" On yes, add `{ "name": "demo-data", "reason": "The user asked for demo data" }` to the plan's `modules`, tell the user you did, and preview again. Never add it without that yes.

## Path B: no plan file

Prefer writing a plan with `brd-to-plan` (it works without a BRD too). If the user only wants a quick project, ask in one message what was not said:

- **Name:** kebab-case (letters, digits, dashes), for example `acme-shop`. Suggest one from the client or product.
- **Client:** display name. Default `Client`.
- **Destination:** parent folder (default: the folder the user is working in; never the kit folder). The project is created at `<destination>/<name>`, which must not exist.
- **Workspace:** `--workspace full` (default: with the AI layer) or `--workspace none` (no AI files in the project).
- **Extra modules**, from the catalog: `--module a,b`. **Pieces to leave out:** `--without c,d` (a preset module or a workspace piece; refused if a chosen module needs it).
- **Options that are not the default:** `--option piece.key=value` (repeatable). `--gateway <name>` is short for `--option payments.driver=<name>` and also adds `payments`. Branch and remote names are options of `git-core` (`base-branch`, `staging-branch`, `production-branch`, `remote`, `client-remote`).
- **Country:** `--country sa` (the default; only `sa` has data).
- **Preset:** `--preset standard` (default) or `--preset bare`.
- **Demo data:** ask yes or no; on yes add `demo-data` to `--module` (local only).
- **Places:** `geo` (countries) is in `standard`, with `geo-city` and `geo-district`; `geo-region` is extra; leave a level out with `--without geo-district`. `shipping` needs `geo-city`.

Preview with `--dry-run`, then run:
`<kit> new <name> --client "<client>" --destination "<destination>" [--preset bare] [--workspace none] [--module ...] [--without ...] [--option ...] [--gateway ...] [--country sa]`

Conflicts between modules and legal items (`legal` in the catalog: for example `wallet`, `commission`, `payments.split`, `payments.saved-cards`) are checked only on Path A. On Path B check the catalog's `conflicts` yourself, tell the user a legal item needs the client's confirmation, and offer a plan file instead.

The install takes a few minutes (composer). Do not interrupt it. `--skip-install` only if the user asks for a quick scaffold: no vendor, no app key, no Postman collection.

The user can also do all of this without an agent: `<kit> ui` (a local web page; typing `asas` alone opens it too) or `<kit> wizard` (questions in the terminal).

## Add a module or a piece to an existing project

`<kit> add <name>... --project "<project folder>"` (backend modules and workspace pieces; the default project is the current folder). It needs a project made by `<kit> new` (records in `.docs/kit/`, including `kit.lock.json`) and a clean git tree; it checks conflicts and dependencies, adds what the module needs, writes its env keys and makes one commit. Options of the added piece: `--option piece.key=value`, `--gateway <name>`. A legal piece or option needs the client's confirmation first: `--acknowledge <name or option id>`, only when the user says the client confirmed it. It prints next steps (for example the migrations to run): give them to the user. `<kit> status --project "<folder>"` shows what the project has against the kit, and `<kit> update --project "<folder>"` brings the files of installed workspace pieces to the kit's version (add `--dry-run` to look first).

A project made by an older PowerShell script has no `kit.lock.json`: `add` says so. Tell the user which kit version made it and that the module has to be added by hand.

## After the command

- **If it fails:** show the real error and the step it stopped at. Do not hide it. A failure is a kit bug: say so and offer to fix the kit.
- **Report plainly:** the project path, the modules and options installed, the workspace and any piece left out, what is in it (backend installed, docs, one initial commit, and the AI layer and tools the workspace has), warnings it printed (for example the queue worker note), and that tests were not run.
- **Next steps for the user (give them, do not run them):**
  - Create an empty MySQL database, set `DB_*` in `backend/.env`, then `php artisan migrate --seed` in `backend/` (`.docs/getting-started.md` has the full first run). With `demo-data`, the seed prints the demo logins and one password and writes them to `.docs/private/demo-logins.md`.
  - The remotes: the command prints the exact `git remote add` lines for this project.
  - Open the folder in Claude Code and start on the custom work (workspace `full`), or start on the business logic (workspace `none`).

## Rules

- Never push, never add remotes, never open or print `.env` files.
- A need the catalog does not cover is custom work (`unmet` in the plan), not something to improvise during the install.
