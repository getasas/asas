---
description: When to use the laravel-boost MCP server, and what not to do with it
---

# MCP server: laravel-boost

The server `laravel-boost` runs inside the local app in `backend/`. It works only after the developer installed the package (see below).

Use it to:

- Read the database schema and the database connections before you write a migration, a model or a query.
- Read the last error and the last log entries when something fails.
- Search the Laravel documentation for the versions this app has installed, before you write framework code from memory.

Do not:

- Change data with its database query tool. Run `SELECT` only. A change to data goes through a migration, a seeder or the app's own code.
- Run a query against anything but the local database.
- Print rows that hold personal data, tokens or passwords. Count them or name the columns instead.

If the server is missing or fails to start, say so plainly and continue without it. The usual cause: the package is not installed yet. The developer runs `composer require laravel/boost --dev` in `backend/`. Do not install it yourself unless asked.
