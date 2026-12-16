# Changelog

## 0.2.0

Records are kept while the account exists and for some years after it is deleted (lead: 5).

- New option `retention-years` (`CONSENT_RETENTION_YEARS`): 1, 2, 5 (default), 10 or `forever`. It has legal weight: another value needs `acknowledged` in the plan file.
- New column `consent_acceptances.account_closed_at`, set when the account is deleted.
- New command `consent:prune`, scheduled daily.
- Upgrade from 0.1.0: run `php artisan migrate`, then the first `consent:prune` dates the records of accounts already deleted: from `users.deleted_at` while the row is still there, and from that run's day for accounts already purged (their records are kept longer, never shorter).

## 0.1.0

First version: privacy policy and terms versions, acceptance records, the gate on signed-in routes, acceptance at sign-up. Messages in Arabic and English.
