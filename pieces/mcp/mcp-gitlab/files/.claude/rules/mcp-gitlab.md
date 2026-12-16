---
description: When to use the gitlab MCP server, and what not to do with it
---

# MCP server: gitlab

The server `gitlab` reads the project's repository host. Use its read tools only. If a tool that comments, merges or changes something is offered, do not call it unless the user asks in this conversation.

Use it to:

- Read a merge request, its notes, its diffs and its pipelines.
- Read an issue or a work item the user names.
- Read why a pipeline or a job failed.

Do not:

- Try to get write access another way (another address, a token, a shell command) to comment, merge, push or start a pipeline. Pushing and merging stay with the user.
- Read projects that are not part of this work, unless the user names them.

If the server is not connected, say so plainly and continue without it. The developer signs in with `/mcp`.
