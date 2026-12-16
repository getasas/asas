---
description: When to use the postman MCP server, and what not to do with it
---

# MCP server: postman

The server `postman` reaches the developer's Postman account. Its tools can create and change things there.

Use it to:

- Read a workspace, a collection or an environment the user names.
- Compare a collection in Postman with the API of this project.

Do not, unless the user asks for it in this conversation:

- Create, update, duplicate or delete a collection, a request, an environment, a mock or a workspace.
- Publish anything or change who can see it.

Never put a real token, password or personal data in a collection or an environment. Use placeholder values.

If the server is not connected, say so plainly and continue without it. The developer signs in with `/mcp`.
