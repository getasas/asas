# consent

Privacy policy and terms versions a user must accept. Admins draft and publish Arabic and English versions; a published version never changes. Every acceptance is kept as evidence: user id, version, hash of the text, language, time, IP and user agent. Signed-in client routes answer 403 until accepted.

Needs `identity`, and the **scheduler** for the daily clean-up.

## Options

| Option | Choices (default first) | What it decides |
|---|---|---|
| `guard` | `client`, `client-provider`, `off` | Which signed-in routes are blocked until accepted |
| `signup` | `required`, `off` | Whether registering needs the acceptance (legal) |
| `on-delete` | `clear`, `keep` | IP and user agent when the account is deleted (legal) |
| `retention-years` | `5`, `1`, `2`, `10`, `forever` | Years the records are kept after the account is deleted (legal) |

## How long records are kept

- While the account exists, its records are never removed, however old.
- `retention-years` counts from the account's deletion (`account_closed_at`). `consent:prune` runs daily and removes what is past it. `forever` removes nothing.
- Choosing fewer years later removes the older records on the next run. They cannot be brought back.
- `consent:prune` also dates records when a deletion skipped the account erasers, using `users.deleted_at`. If the account row is already gone, the count starts on the day of that run.
- **Any soft delete of a user counts as deleting the account.** A project that suspends users must use `is_active`, not a soft delete.
- With `on-delete=clear`, what remains after the account row is purged is a user number, a version and a date. Ask the client's lawyer whether that is enough proof, or which identifier must be kept.
- Say the period in the client's privacy policy. Database backups follow their own retention.
- There is no hold for one user in a dispute: to stop all removal, set `forever`.
