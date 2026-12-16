---
description: One home per file, indexed and consistently named
paths:
  - ".docs/**"
---

# Workspace organization

| Path | Holds | Never holds |
|---|---|---|
| `backend/` | Laravel app, tests, config, `README.md` | Project docs, editor folders |
| `.docs/` | Committed project memory: decisions, modules, handoffs, deploy, Postman, `current-status.md` | Code, scratch files |
| `.docs/private/` | Local only (briefs, PDFs, scratch); never committed | Anything the team needs |
| `.claude/` | `rules/`, `skills/`, `agents/`, `hooks/`, settings | Project documentation |

- Decide the category before creating a file. Keep each folder's `README.md` index current.
- Names: English kebab-case; add a two-digit prefix only where order matters. Code follows framework naming.
- Every Markdown file starts with one `# Title`.
- Prefer small focused files over one large file.
- Create a folder only when its first file arrives. No empty placeholders.
- When moving files, update every reference and check no link breaks. Say what was deleted and why.
- Scratch and intermediate output go outside the repo. Generated artifacts are either canonical (Postman) or ignored.
- Secrets never go in any file; `.env` stays ignored.
- When unsure where something belongs, ask.
