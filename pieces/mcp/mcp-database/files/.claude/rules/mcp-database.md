---
description: When to use the dbhub MCP server, and what not to do with it
---

# MCP server: dbhub

The server `dbhub` runs SQL on the developer's local database. It is set up read-only, on `127.0.0.1` only, in `.mcp/dbhub.toml`.

Use it to:

- Look at the real tables, columns and indexes before you write a migration or a query.
- Check what a seeder or a test left in the local database.
- Explain a slow query with `EXPLAIN`.

Do not:

- Change `.mcp/dbhub.toml` to another host, or add a second source. A staging or production database is never reached through this server.
- Turn off `readonly`, or try to change data another way through it. A change to data goes through a migration, a seeder or the app's own code.
- Print rows that hold personal data, tokens or passwords. Count them or name the columns instead.

If the server is missing or fails to start, say so plainly and continue without it. The usual cause: the three `LOCAL_DB_` variables are not set on this machine.
