# {{PROJECT}}: rules for AI agents

Client: {{CLIENT}}. Laravel API in `backend/`. Created with Asas v{{KIT_VERSION}} on {{DATE}}.

<!-- Loaded every session, so it stays small: this file and the rules in .claude/rules/ without `paths:`. Rules with `paths:` load when Claude reads or edits a matching file. -->

## Where things live

- `backend/`: the Laravel app. The only folder the client repository receives.
- `.docs/`: committed project memory (decisions, module docs, `current-status.md`). `.docs/private/` is local only (BRDs, PDFs, scratch): never commit it.
- `.claude/rules/`: the rules, loaded by Claude Code itself (core ones every session, the others when their files are touched). `.claude/skills/`: skills, each with its own description.
- `.docs/kit/kit.profile.json`: which modules this project has. Check it before assuming a module exists.

## Source of truth, in order

1. What the user asked now. 2. The code and its tests. 3. `.docs/`. 4. Official docs. If two sources conflict, say so and ask.

## Always

- Read `.docs/current-status.md` at the start of a task and update it at the end.
- Never read or print `.env` files, keys or tokens. Never put secrets in code, docs or commits.
- No AI mention in commits, code or docs.
- Do not add layers or abstractions nothing calls.

## Stop and ask the user

Money, privacy, authentication, retention, third-party providers, anything that changes behaviour clients already rely on, any destructive data operation.

## End of every task

Say what changed, what was verified and what was not.
