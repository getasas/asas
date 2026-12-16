---
description: Do not run the full test suite on every change; targeted tests when quick, full suite before delivery or when asked
---

# Tests on demand

- Write tests with each module or behaviour change. Running the whole suite is not part of every change.
- While working, run a targeted test (one file or `--filter`) only when it is the fast way to check the change.
- Run the full suite before delivery, before a milestone, or when the user asks.
- Tests in `backend/` use sqlite in memory. Format only the files you touched (`vendor/bin/pint <files>`).
- A general "continue" or "implement" does not require a full run.
- Say honestly what was run, what passed or failed, and what was not run. Never claim a check that did not happen.
- A failing test is reported, not hidden. Do not commit work you know is failing.
- A collection-only or docs-only change needs no application tests.
