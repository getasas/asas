---
description: When to use the github MCP server, and what not to do with it
---

# MCP server: github

The server `github` reads the project's repository host. It is set up read-only: its write tools are not offered.

Use it to:

- Read a pull request, its review comments and its checks.
- Read an issue the user names.
- Read why a CI run failed.

Do not:

- Try to get write access another way (another address, another token, a shell command) to comment, merge, push or change settings. Pushing and merging stay with the user.
- Read repositories that are not part of this project, unless the user names them.
- Print the token or ask the user to paste it into the chat.

If the server is not connected, say so plainly and continue without it. The usual cause: the variable `GITHUB_PAT` is not set on this machine.
