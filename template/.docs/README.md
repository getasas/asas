# {{PROJECT}}: project docs

Committed project memory, in the agency repository only: the client repository receives `backend/` alone, so nothing here reaches the client. Local-only material (BRDs, PDFs, client files, scratch) goes in `.docs/private/`, which git ignores.

| Path | What goes there |
|---|---|
| `current-status.md` | Where the project is now. Updated at the end of every task. |
| `decisions/` | One file per decision (`NNNN-slug.md`, from `0000-template.md`), including council records. |
| `kit/` | What Asas installed (`kit.profile.json`, `kit.lock.json`, and `kit.plan.json` when the project came from a plan file). Written by the kit; do not edit by hand. |
| `private/` | Local only, never committed. |

Every other file and folder here says what it is for in its own title or `README.md`.

Rules: kebab-case file names, two-digit or four-digit prefixes where order matters, a `README.md` in every folder that grows past a few files.
