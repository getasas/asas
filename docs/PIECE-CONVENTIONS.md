# Piece conventions

Rules every piece follows, so a project can take any selection of them. Backend modules also follow [MODULE-CONVENTIONS.md](MODULE-CONVENTIONS.md).

## Words

| Word | Meaning |
|---|---|
| Piece | Anything a project can get or leave out |
| Kind | `module` (a backend module, in `modules-optional/`), or `ai`, `docs`, `tool`, `mcp` (in `pieces/<kind>/<name>/`) |
| Module | A piece of kind `module` |
| Preset | The backend modules a project starts with: `standard` or `bare` (`profiles/*.json`) |
| Workspace | The pieces beside the backend a project starts with: `full` or `none` (`profiles/workspace/*.json`) |

## The one rule

**An agent never reads an instruction about something that is not installed.** So:

- A piece's text names (in backticks) only its own rules, skills, agents, commands and files, or those of a piece in its `depends`.
- A shared file (`CLAUDE.md`) is short and true for any selection. An instruction about a tool lives in that tool's piece.
- A sentence that needs two pieces lives in a small piece that depends on both (`ai-gitship` needs `ai-git` and `gitship`).
- There is no generated text. Only JSON files are built from several pieces (`merge/`).

`asas catalog --lint` checks this. Run it after any change to a piece or to `template/`.

## The contract (`piece.json`)

```json
{
  "name": "ai-council",
  "title": { "en": "Decision council", "ar": "مجلس القرارات" },
  "kind": "ai",
  "version": "0.1.0",
  "status": "ready",
  "group": "AI workflow",
  "summary": "One line in user words, shown by the web page and the wizard.",
  "description": "What the piece is and what it brings.",
  "depends": ["ai-core"],
  "conflicts": [],
  "legal": false,
  "template": [".claude/rules/council-decisions.md", ".claude/skills/llm-council/**"],
  "provides": { "rules": ["council-decisions"], "skills": ["llm-council"], "agents": [], "commands": [], "paths": [] },
  "options": [],
  "requires": { "machine": [], "secrets": [] }
}
```

| Field | Rule |
|---|---|
| `name` | Unique across all kinds. Prefix by kind where it helps: `ai-`, `docs-`, `mcp-` |
| `kind` | Must match the folder `pieces/<kind>/` |
| `depends` | Pieces (of any kind) this one needs. They are added when missing; a needed piece cannot be left out |
| `conflicts` | Pieces that cannot be installed with this one. A variant is a piece that conflicts with the one it replaces (`ci-github` with `ci-gitlab`) |
| `always` | `true`: the piece cannot be left out (`git-core`) |
| `template` | The files of `template/` this piece owns: a file, or a folder ending with `/**`. When the piece is not chosen the installer removes them. Every file of `template/` outside `backend/` has exactly one owner |
| `provides` | The names other text may use: its rule, skill and agent names (they must match its files), its commands, and paths a text may point at |
| `options` | A choice (`choices`, `default`) or free text (`"type": "text"`, `pattern`, `default`). `var` names a placeholder the value fills (`"var": "BASE_BRANCH"` fills `{{BASE_BRANCH}}` in every text file of the project). Each needs `structural` and `reversible` |
| `requires.machine` | Programs the developer's machine needs |
| `requires.secrets` | Names of keys the developer must supply. Never values |

A piece has no `covers` (a BRD does not ask for it) and no `env`.

## What a piece can carry

| Folder | Use |
|---|---|
| (none) | The first pieces only own files of `template/` |
| `files/<path>` | Files copied into the project at the same path from its root (`files/.claude/rules/x.md` lands in `.claude/rules/x.md`). Never written over a file that is already there. A new piece carries its files here |
| `merge/<path>.json` | Its part of a JSON file several pieces share (`.claude/settings.json`, `.mcp.json`). Objects merge by key, lists are joined without duplicates, the same key with two values is an error (`E_MERGE`). The shared file must not also exist in `template/` |
| `README.md`, `CHANGELOG.md` | What it is and when to leave it out; one entry per version |

Not built, on purpose (council): text fragments, links between two pieces, variant folders inside a piece. They come only when a real case needs one.

## Add or change a piece

1. Folder `pieces/<kind>/<name>/` with `piece.json`, `README.md`, `CHANGELOG.md`.
2. Put its files in its own `files/` folder (not in `template/`; only the first pieces own files of `template/`, listed in `template`); list what it `provides`, carried files included.
3. Add it to `profiles/workspace/full.json` (and `none.json` unless its kind is `ai`) when every project should start with it. An MCP server is in no preset: it needs keys, so it is chosen.
4. `asas catalog --lint`, then `asas catalog --write` (the file agents read). When you work on a copy of the Asas source, also run its snapshot test of a default project.
5. Bump `version` and add a `CHANGELOG.md` entry for every later change.

## Variants

A variant is a piece that replaces another (`ci-github` for `ci-gitlab`, `queue-supervisor` for `queue-worker`, `gitship-bash` and `ai-gitship-bash` for `gitship` and `ai-gitship`, `deploy-docker` for `deploy`).

- It lists the piece it replaces in `conflicts` (either side is enough).
- It may provide the same names as the piece it replaces (`ship-message`) and carry the same paths: the two are never installed together. With three providers of one name, every pair must conflict.
- It is in no preset. It is chosen with `--module <variant> --without <replaced>` (in a plan file: the variant under `modules`, the replaced piece under `without`). Without the `--without` the engine refuses with `E_CONFLICT`.
- A text may name something any provider gives, when one of them is in its `depends`.

## MCP pieces

Kind `mcp`, in `pieces/mcp/<name>/`.

- One server per piece: `merge/.mcp.json` holds its one entry under `mcpServers` (a remote server needs `"type": "http"`). No secret in it: keys come from the developer's environment through `${VAR}` or `${VAR:-default}`.
- One rule in `files/.claude/rules/<piece>.md`: when the agent uses the server and what it must not do. List it in `provides.rules`.
- `depends` holds `ai-core`. In no preset: each server is chosen.
- `requires.secrets` lists the key names. Two more fields, read by people, not by the engine: `requires.suppliedBy` (key name to `developer` or `client`) and `requires.signIn` (one sentence, or `none`).
- Read-only where the vendor has a switch (in the address, a header or a config file); otherwise the rule asks for it. A server that writes by design is `"legal": true` (`mcp-memory`).
- No empty JSON object in a merge file (`"env": {}` would be written as `[]`).

## Project records and updates

`kit.lock.json` (in the project's `.docs/kit/`, at the root of a project made before 2026-12-14; version 2) records `files`: for each file a piece installed, its path, piece and sha256. `asas update` compares three hashes per file, the lock, the disk and the kit today: a file the project did not touch is replaced; a local edit to a file the kit did not change is left alone; when both changed, the local file stays and the kit's copy is written beside it as `<file>.kit-new` (also for the shared JSON files, `settings.json.kit-new`). The developer merges it by hand and deletes it; `asas status` lists it until then. The lock gets `lastUpdate` (kit version, commit, date) after an update. A "living" file the project keeps writing (`.docs/current-status.md`, `docs/current-status.md` in an older project, `PieceFiles::LIVING`) is never updated and never reported as edited. A project whose lock has no `files` runs `asas adopt` once. Backend modules are never updated or removed by the kit.

## Checks

| Check | Says |
|---|---|
| `asas catalog --lint` | Every template file has one owner; `provides` matches the files, a piece's own `files/` included; no text (also in `files/`) names something outside the piece's dependencies; the workspace presets are complete; every module and piece has a `title` in English and Arabic and no two share one (`L_TITLE`); every message of the shell and of a translated module has its Arabic line (`L_TR_*`) |

The lint reads names, not meaning: a sentence that describes a missing tool without a backticked name passes. Text about backend modules ("when the admin module is installed") is not judged.
