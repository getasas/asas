# Asas

Asas makes a new Laravel API project for you: the backend, the features you pick, and the files Claude Code reads, ready to run.

![The Asas page, step one: a project named my-shop, with a live preview of the folder it will create](https://raw.githubusercontent.com/getasas/asas/main/docs/asas-page.png)

**This is a beta.** It is free to use and the source is available, but it is not open source: read `LICENSE.md`.

## Install

You need PHP 8.3 or newer, [Composer](https://getcomposer.org) 2, git, and MySQL to run the project you make. Asas itself needs only the first three.

```sh
composer global config repositories.asas vcs https://github.com/getasas/asas
composer global require "asas/asas:~1.0@beta"
asas doctor
```

The first line tells Composer to get Asas from GitHub.

`asas doctor` checks your machine and says how to fix anything missing. If your terminal says `asas` is not found, Composer's global `bin` folder is not on your PATH: [docs/INSTALL.md](docs/INSTALL.md) shows how to add it on Windows, Mac and Linux.

## Make your first project

```sh
asas
```

The page opens in your browser: three steps (Project, Features, Review and create), then the project is made. The same in one line, with no page:

```sh
asas new my-shop --client "My Client"
```

This takes a few minutes: it installs the backend and its packages. Then run it, the same way for both (`cd` into the `backend/` folder of the project you made):

```sh
cd my-shop/backend
# create an empty MySQL database, then put its name and login in the file .env
php artisan migrate --seed
php artisan serve
```

`asas wizard` asks the same questions in the terminal.

On Windows keep the project folder short (the folder and the project name together under about 148 characters, for example `C:\work`): Windows stops a path at 260 characters, and `asas` tells you before it creates anything.

When the server runs, sign in as the sample admin with a `POST` to `/api/v1/admin/auth/login`:

```json
{ "login": "admin@info.com", "password": "12345678" }
```

This account exists **only in the local and testing environments**. Asas has no command for the first real admin yet: you create it yourself before you deploy. Every route is in the Postman collection at `.docs/my-shop.postman_collection.json`; import it into Postman. There is no Swagger page.

Later, `asas add favorites` adds a module to a project (run it inside the project), and `asas status` shows what the project has and what changed.

[docs/INSTALL.md](docs/INSTALL.md) has every step with what you should see, and what to do when one fails.

## What you get

- A Laravel 13 API in `backend/`, in a git repository, with messages in Arabic and English.
- Features you choose, called modules. Each has options with a default. `asas catalog` lists them: 37 app modules (sign-in, admin, notifications, bookings, payments, subscriptions and more) and 36 workspace pieces.
- Rules, skills and hooks for Claude Code in `.claude/`, already set up. Or leave them out with `--workspace none`.
- A `.docs/` folder for the project's status and decisions, and a `gitship/` folder for delivery with git.

## What it is not

- Laravel 13 **API** only. No web or mobile front end is made.
- Saudi Arabia first. Other countries are not supported yet, apart from phone number formats.
- A beta with **no promised support**.
- Payments, invoices and tax were **not** tested with a live gateway. Test them yourself before real money moves.
- Tried on **Windows 11 only**. Mac and Linux are not tested yet.

## Update, remove, report a problem

```sh
composer global update asas/asas     # update
composer global remove asas/asas     # remove
composer global config --unset repositories.asas     # forget the GitHub address
```

The page also saves your plan as a file (by default `Documents\<project>.json` in your home folder): delete it too when you remove everything. To delete a project on Windows use Explorer or `rd /s /q <folder>`, not `rm -rf` (the project has links inside `backend/vendor/kit`).

Projects you already made keep working without Asas. [docs/INSTALL.md](docs/INSTALL.md) has the details, including the Claude skills `asas install-skills` copies.

To report a security problem, read [SECURITY.md](SECURITY.md) and do not open a public issue. For anything else, open an issue. To help, read [CONTRIBUTING.md](CONTRIBUTING.md).

Third-party code inside Asas keeps its own licence: see `THIRD-PARTY-NOTICES.md`.
