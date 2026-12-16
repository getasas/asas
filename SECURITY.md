# Security

Asas is in beta. It runs on your machine and writes code into projects. A flaw in it can reach every project made with it, so please report it privately and not in a public issue.

## How to report

Use GitHub private vulnerability reporting: open <https://github.com/getasas/asas/security/advisories/new> and describe the problem there. Only the owner can read it.

There is no e-mail address for reports. Please do not publish details of a problem anywhere public until it is fixed.

Please include: what you found, the Asas version (`asas --version`), your operating system and PHP version, and the steps to repeat it.

## What to expect

Asas has no paid support in the beta: a report is read and answered as time allows, with no promised date.

## Versions covered

Only the newest version of Asas gets fixes. A project already created does not update by itself, so each release says in its notes what to change in an existing project when a fix needs it.

## Not security reports

- Problems in Laravel or in a package that Composer installs: report them to that project.
- The money, tax and legal parts were not tested against live services (see `README.md`). A gap there is a normal bug report, but do not rely on them for real payments until you have checked them yourself.
