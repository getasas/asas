---
description: When to use the sentry MCP server, and what not to do with it
---

# MCP server: sentry

The server `sentry` reaches the error tracker of the running product. What it shows is production data.

Use it to:

- Read an error the user names, its stack trace and how often it happens.
- Find the errors of a release or of an endpoint you are fixing.

Do not, unless the user asks for it in this conversation:

- Resolve, ignore, assign or change an issue.
- Create or change a project, a team, a key or a setting.

Error events can hold personal data of real users. Do not copy names, phones, emails, tokens or request bodies into code, commits, docs or the chat. Quote the error message and the stack frames only.

If the server is not connected, say so plainly and continue without it. The developer signs in with `/mcp`.
