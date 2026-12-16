---
name: daily-report
description: "Write the copy-ready daily status report (email shape) from today's real git activity and .docs/current-status.md. Use when the user asks for a daily report, today report, end-of-day report or what was done today."
---

# Daily report

When the user asks for a daily report:

1. Find out what happened today yourself; do not ask: `git log --all --since="<today> 00:00" --no-merges`, `git status`, `git worktree list`, `.docs/current-status.md`.
2. Cover the whole day: every feature, fix and refactor, grouped under the headings below. Omit an empty group.
3. Plain business wording: no commit prefixes, hashes or file paths. Uncommitted work is "in progress". Never say something was tested unless it was.
4. Use this shape inside one fenced `text` block so it can be copied. No Markdown inside it.

```text
Dear <recipient>,

Here is my daily status report for today:

1. What I worked on today (<project>):

Features and updates:
- ...

Security and data fixes:
- ...

Bug fixes:
- ...

Maintenance:
- ...

2. What I will work on tomorrow:

- ...

3. Blockers and issues:

- ...

Best regards,
<name from git config user.name>
```

5. Ask for the recipient's name only if it is not already known. Write "None at this time." when there is no blocker; never leave a real one out unless the user tells you to.
6. After the block, say in one or two lines what you guessed (for example tomorrow's plan).
