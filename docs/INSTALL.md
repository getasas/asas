# Install Asas and make a first project

Asas is a Composer package. One command puts the `asas` command on your machine. It sends nothing anywhere and stores no secret.

This guide goes from nothing to a running project. It was followed on Windows 11. Mac and Linux were **not** tried: the commands for them below are the standard ones, so tell us if one is wrong.

## 1. What you need

- PHP 8.3 or newer on the command line, with the extensions `json`, `mbstring`, `ctype`, `curl`, `dom`, `fileinfo`, `openssl`, `pdo`, `tokenizer` and `xml`. Most PHP installs have them.
- Also useful: `zip` (faster Composer downloads), `pdo_mysql` (the app connects to MySQL) and `pdo_sqlite` (the project tests). `asas doctor` checks all of them.
- [Composer](https://getcomposer.org) 2.
- git, with your name and e-mail set (`git config --global user.name "..."`, `git config --global user.email "..."`). Asas makes the first commit of the new project.
- MySQL, to run the project you make. Asas itself does not need it.

## 2. Install

```sh
composer global require "asas/asas:~1.0@beta"
```

Write `~1.0`, not `^1.0`. On Windows, Composer runs through `cmd`, which drops the `^` even in PowerShell and even inside quotes; Composer then fails with "exact version match". `~1.0@beta` means the same range (1.0 up to, not including, 2.0) and works in PowerShell, `cmd`, Git Bash, zsh and bash.

From version 1.0.0, when Asas is no longer a beta, the short line is enough: `composer global require asas/asas`.

## 3. Put `asas` on your PATH

Composer puts commands in its global `bin` folder. Find it:

```sh
composer global config bin-dir --absolute
```

Then check that a new terminal finds the command:

```sh
asas --version
```

If it says "not found", add that folder to your PATH and open a new terminal.

- **Windows.** Open Settings, search for "environment variables", choose "Edit environment variables for your account", select `Path`, then New, and paste the folder. Usually it is `%APPDATA%\Composer\vendor\bin`.
- **Mac (zsh).** `echo 'export PATH="$PATH:<the folder>"' >> ~/.zshrc`
- **Linux (bash).** `echo 'export PATH="$PATH:<the folder>"' >> ~/.bashrc`

Replace `<the folder>` with what Composer printed.

## 4. Check the machine

```sh
asas doctor
```

It checks PHP and its extensions, Composer, git, your git name and e-mail, a free port for the web page, and whether Claude Code is installed. Each line says `ok`, `info` or `FAIL`, and a `FAIL` says how to fix it. Fix it, open a new terminal, and run it again. It changes nothing on your machine.

## 5. Make a project

Type:

```sh
asas
```

The page opens in your browser (`asas ui` does the same). It has three steps: Project, Features, Review and create. When you press create, the project is made. If your browser does not open, copy the link it prints.

The same in one line, with no page:

```sh
asas new my-shop --client "My Client"
```

The one-line form uses the `standard` preset (16 app modules: sign-in, admin, pages, devices, countries and cities, banners, contact form, delivery zones, change history, feature switches, settings, notifications, categories, saved addresses) and the full workspace for Claude Code. It runs Composer inside the new project, so it takes a few minutes. The project folder is made in the folder you are in; `--destination <folder>` puts it elsewhere.

Other ways to choose features:

- The page works on your machine only; nothing is sent anywhere.
- `asas wizard` asks the same questions in the terminal.
- `asas catalog` lists everything a project can have, and `asas new --help` lists the flags (`--module`, `--without`, `--option`, `--preset bare`, `--workspace none`).

When it ends you have a folder with `backend/` (a Laravel 13 API), `.claude/` (rules and skills for Claude Code), `.docs/`, `gitship/` and `CLAUDE.md`, in a git repository with one commit.

## 6. Run it

Go into the `backend/` folder of the project you made (here `my-shop`):

```sh
cd my-shop/backend
```

1. Create an empty MySQL database (for example `my_shop`).
2. Open `backend/.env` and set `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`. The file already exists, and the app key is already set.
3. Make the tables and the sample data:

   ```sh
   php artisan migrate --seed
   ```

4. Start the server:

   ```sh
   php artisan serve
   ```

   The API is at `http://127.0.0.1:8000/api/v1/...`.

The project's own `.docs/getting-started.md` repeats these steps and adds two for later: a queue worker (`php artisan queue:work`; without it, work the modules queue, such as notifications, is never done) and a scheduler cron line.

## 7. Sign in and read the API

The seed creates sample accounts (`admin@info.com`, `supervisor@info.com`, `client@info.com`, `guest@info.com`, all with the password `12345678`). Sign in as the admin with a `POST` to `/api/v1/admin/auth/login` and this body:

```json
{ "login": "admin@info.com", "password": "12345678" }
```

The answer has `"status":"success"` and a token. Send it as `Authorization: Bearer <token>` on the next calls.

**These accounts exist only in the local and testing environments.** Do not use them on a server. Asas has no command for the first real admin yet: create that account yourself (for example in `php artisan tinker`, or ask Claude Code to write a seeder) before you deploy. The project's `php artisan check:production` fails while the sample accounts exist.

The API documents are a Postman collection, not a Swagger page: import `.docs/<project>.postman_collection.json` into Postman (here `.docs/my-shop.postman_collection.json`). It lists every route.

## 8. Work on it with Claude Code

The new project already has its rules and skills in `.claude/` and its first-read file `CLAUDE.md`. Open the folder in Claude Code and start.

To let Claude Code start projects from a plan or a client document, copy Asas's two skills (`start-laravel-app` and `brd-to-plan`) into your Claude skills folder:

```sh
asas install-skills
```

It copies into `<home>/.claude/skills`, or `<CLAUDE_CONFIG_DIR>/skills` when that variable is set. An older copy of these two is replaced; other skills in the folder are not touched. Restart Claude Code after it. `--dry-run` shows what it would do.

## Update

```sh
composer global update asas/asas
asas install-skills
```

Run `asas install-skills` after an update: the skills in your Claude folder are copies. A project you already made does not change when you update Asas.

## Remove

```sh
composer global remove asas/asas
```

Then delete what Asas left, if you do not want it:

- the two skills `start-laravel-app` and `brd-to-plan` in your Claude skills folder;
- the logs of past installs made with `asas ui` and `asas wizard`: `%LOCALAPPDATA%\Asas` on Windows, `~/.local/state/asas` on Mac and Linux;
- the cache of PHP packages that makes the next project start faster: `%LOCALAPPDATA%\Asas\cache` on Windows, `~/.cache/asas` on Mac and Linux (`KIT_CACHE` moves it).

Projects you created with Asas are not touched: they do not need Asas to run.

## When something fails

| What you see | What to do |
|---|---|
| `asas` is not found | Add Composer's global `bin` folder to your PATH (step 3), then open a new terminal. |
| Composer says "requires asas/asas 1.0@beta (exact version match)" | Your line has `^1.0`: Windows drops the `^`. Use `composer global require "asas/asas:~1.0@beta"`. |
| `asas doctor` shows `FAIL` | Read the line: it says what is missing and how to fix it. Open a new terminal after the fix. |
| `asas new` stops part-way | The folder has a `.kit-incomplete` marker. Run the same command again with `--replace-failed`, which deletes that unfinished folder first. |
| `asas ui` says the port is busy | Run `asas ui --port 8899`, or any free port. |
| `migrate` says connection refused or access denied | MySQL is not running, or `DB_*` in `backend/.env` is wrong. |
| The sample admin does not exist | The sample accounts are made only when `APP_ENV` in `backend/.env` is `local` or `testing`. Set it, then run `php artisan migrate:fresh --seed` (this empties the database). |

To report a bug, open an issue in the public repository with the output of `asas --version` and `asas doctor`, your operating system and what you ran. For a security problem, read `SECURITY.md` and do not open a public issue.
