---
description: When to use the mem0 MCP server, and what not to do with it
---

# MCP server: mem0

The server `mem0` is a memory kept by an outside service. What is saved there leaves this machine.

Use it to:

- Search for what earlier sessions saved about this project, at the start of a task where a past decision may matter.

Save a memory only when the user asks you to remember something, in this conversation. Then save one short fact: a decision, a preference, a trap.

Never save:

- A secret, a token, a password, a connection string or anything from an environment file.
- Personal data of real people, or the client's business data.
- Source code. The repository already holds it.

Do not update or delete a memory, and never delete all memories, unless the user asks for exactly that.

A memory can be old or wrong. The repository and the project's docs win when they differ. Decisions of the project still go in `.docs/decisions/`.

If the server is not connected, say so plainly and continue without it. The developer signs in with `/mcp`.
