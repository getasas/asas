---
description: When to use the figma MCP server, and what not to do with it
---

# MCP server: figma

The server `figma` reads the design files the developer's Figma account can open. Some of its tools can also write to a file.

Use it to:

- Read a screen the user links, to learn which fields, states and lists the API must serve.
- Check a response shape against the screen that shows it.

Do not, unless the user asks for it in this conversation:

- Create or change a file, a frame, a component, a variable or a comment.
- Open design files other than the ones the user links.

A design is the client's work. Do not copy its images or texts into the repository unless the user asks.

If the server is not connected, say so plainly and continue without it. The developer signs in with `/mcp`.
