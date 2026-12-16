# Module conventions

A module is a piece of kind `module`. The pieces of the other kinds (AI packs, docs, tools, MCP servers) follow [PIECE-CONVENTIONS.md](PIECE-CONVENTIONS.md).

Rules every module in `modules-optional/` follows, so modules built in parallel by different sessions fit together in one project.

## 1. Morph aliases: each module registers its own

Polymorphic columns (`owner_type`, `approvable_type`, `notifiable_type`, ...) store a short alias, never a class name, so a class can move without a data migration.

- A module that replaces another module's default seam (bookings binds `NoPricing` for `ServicePricing`, offers replaces it) binds its implementation in its own `boot()`, not `register()`: every `register()` has run by then, so the replacement wins whatever the provider order.
- A module registers aliases **for the models it owns, in its own service provider's `boot()`**: `Relation::morphMap(['wallet' => Wallet::class])`. Never in `AppServiceProvider`, never for another module's model.
- Alias = the singular snake_case model name (`user`, `ledger_account`, `approval_request`). If two modules could clash, prefix with the module name.
- Do not call `Relation::enforceMorphMap()` from a module: a project turns it on once every model it stores is mapped.
- Registered today: `user` (identity), `ledger_account`, `ledger_entry` (ledger), `wallet` (wallet), `approval_request` (approvals), `chat_thread`, `chat_message` (chat), `review` (reviews). The platform owner in the ledger is the fixed string `platform` (id 0), not a model.

## 2. Migration timestamps: the day you write it, one block per module

Laravel runs migrations in file-name order across all modules, and a developer's `make:migration` is named with today's date and time. So a kit migration must never be dated after today: a migration a project developer writes today that changes a kit table would sort before it and fail on `migrate:fresh` (table does not exist). `asas catalog --lint` fails with `L_MIGRATION_DATE` on any module or template migration dated after today (UTC).

- Name a new migration with **the date of the day you write it**, never a later one. Pick a distinct sequence number inside that day; a parallel worker takes its own block in its prompt (for example `2026_12_16_000300` to `2026_12_16_000999`), and each module takes a block of 100 inside it (`..._000100` ledger, `..._000200` wallet) and numbers its files inside the block. A higher sequence number, not a later date, keeps one module after another.
- A module's migrations must sort **after** those of every module in its `depends` (wallet's `wallets` has a key to `ledger_accounts`, so 000200 follows 000100).
- Never rename or re-date a migration that has shipped to a project: that project's `migrations` table holds the old name, and a renamed copy would create the table twice. A change to a shipped table is a new migration in the module's block, unless the module states it is not an upgrade (as wallet 0.2 does) and ships fresh migrations instead. One exception was made on 2026-12-16: 23 migrations dated up to `2027_01_22` were renamed to `2026_12_16_000300` and up, in the same order, because of the rule above. Projects made before that keep the old names (their files and their `migrations` rows); nothing re-runs. Do not copy new module files over such a project by hand, and `asas add` into one can sort a new module before dependencies the project holds under 2027 names (a plain `migrate` is fine; a `migrate:fresh` of that project can fail).

## 3. `module.json` `"depends"`

- List every module whose tables, classes or route groups yours uses (`"depends": ["identity", "ledger"]`). The installer resolves them first, adds them when missing, refuses cycles, and refuses to leave out a module another one needs.
- Do not list core (`App\Support\*`, the template): it is always there.
- Optional integrations (works with notifications if installed) are not `depends`: check with `class_exists` or the registries (`UserRelations::has`, `RouteGroups::middleware`) and stay quiet when absent.
- Bump `version` in both `module.json` and, for a package module, `composer.json` (the same number; `asas catalog --lint` fails with `L_VERSION` when they differ) and add a `CHANGELOG.md` entry for every change; say plainly when a version is not an upgrade for projects on the previous one.
- Display-only catalog fields (`title`, `{ "en": ..., "ar": ... }`, the name the web page and the wizard show, 1 to 4 words, unique, checked by `asas catalog --lint` as `L_TITLE`; `group`, the module's topic; `summary`, one line in plain user words of at most 90 characters; option `label`, 2 to 5 words; option `choiceLabels`, 2 to 4 words per word choice) need no version bump or CHANGELOG line: no project reads them, only `asas ui` and `asas wizard`. Every new module must have them (the topics are listed in `catalog.index.json`; `tools/build-catalog-index.ps1` warns when a summary or label is missing).
- An option is a choice (`choices`, `default`) or, rarely, free text: `"type": "text"` with a `pattern` (as a piece's option). A module's text option still lists example `choices` that match the pattern, because the frozen PowerShell scripts know only choices. What a pattern cannot say is checked in the engine (`Kit\Plan\Options`); `identity.user-types` is the one such option.
- Set `"queue": true` when the module queues work (jobs, queued notifications): the handover then warns that a queue worker must run. A module that needs a JWT secret lists `JWT_SECRET` in its `env`; the summary then says to run `php artisan jwt:secret`.

## 4. Money

- Amounts are integers in minor units through `App\Support\Money`; no floats. The currency is `config('project.currency')` (`App\Support\ProjectCurrency::code()`), not a module's own env key.
- The platform holds no users' money (lead, 2026-12-09). A module that records money movements posts them through `Modules\Ledger\Ledger::post()` only, with the business event or the gateway's own id in the idempotency key, and adds its account types with `AccountType::register()` in its provider.
- Rounding goes through `Modules\Ledger\Support\Allocator` and `VatLine` (VAT per line, invoice total = sum of lines); record the rule and VAT rate on the entry.
- **Every money module has a test that uses `Modules\Ledger\Testing\LedgerConformance`** (journal balances, replay posts nothing, rounding stable, many postings stay consistent). Wallet's `WalletConformanceTest` is the smallest example.
- A reporting module (dashboard-stats) reads money only from ledger lines, never from a source module's own columns, and owns its links to the modules it reports on (`links/<source>/`), so a source module needs no change to be counted.

## 5. Tests that need MySQL

A test that needs a server database (row locks across processes) skips in `setUp()` **before** `parent::setUp()` when `DB_CONNECTION` is sqlite. Skipping later, after `DatabaseTruncation` has booted, marks the in-memory database as migrated and leaves the `RefreshDatabase` tests after it with no tables. Say in the test and the README that a skip is not a pass.

## 6. Tests do not read the project's option values

A project sets options in its `.env` (`PAYMENTS_CAPTURE=manual`), and Laravel loads that file when the tests boot, so a test that assumed the default failed in such a project (14 failures in the first real project). One rule for the whole kit:

- **The template pins the options; a test sets any other value itself.** `asas new` and `asas add` write one `<env name="..." value="<default>" force="true"/>` line into the project's `phpunit.xml` and `phpunit.mysql.xml` for every **option** of every installed module, so a test always starts from the module's defaults whatever the project chose. A test that needs another value sets it with `config([...])` in `setUp()` or in the test (that line is what says what the test is about).
- So a module's options must be declared in `module.json` with their `env` (the install contract already requires it). An env that is not an option (a secret, a URL, a timezone) is not pinned: a test never reads it from `.env` either, it sets the config key it needs.
- Never write a test that passes only because `.env` holds a certain value. Check a module before shipping by running its tests with a non-default option in `.env`.

## 7. Messages in Arabic and English

The recipe for one module is the list below; the check at the end of this section keeps every module complete.

- **The English sentence is the key.** A message is `__('English sentence')` with a plain single-quoted string and `:placeholders`. No `en.json`, no `messages.*` keys, no interpolation, no ternary inside `__()`, no sentence glued from pieces. For a choice use `match` with one full sentence per case.
- **Each owner keeps its own Arabic file, never merged into another:**

  | Owner | Arabic file | Loaded by |
  |---|---|---|
  | The shell (`template/backend/app`, `bootstrap/app.php`) | `template/backend/lang/ar.json` | The framework |
  | A shell module (`template/backend/modules/<Name>`) | `template/backend/modules/<Name>/lang/ar.json` | Its provider (`loadJsonTranslationsFrom`) |
  | A package module | `modules-optional/<name>/lang/ar.json` | `ModuleServiceProvider::boot()` |
  | A copy-in module | `modules-optional/<name>/files/lang/modules/<name>/ar.json` | `CoreServiceProvider::boot()` (every folder of `lang/modules/`) |

  A link's messages go in the `ar.json` of the module that owns the `links/` folder. A module added later brings its file with it; the engine needs no change.
- **A module may use a line it does not own** only when the shell has it, or a module in its `depends` has it. Otherwise it repeats the line in its own file, with the same Arabic (two different Arabic lines for one key is an error: a project would show either).
- **A new message and its Arabic line land in the same commit.** The Arabic is natural Modern Standard Arabic for the whole sentence, with the same `:placeholders`.
- **Validation.** Rule messages are the shell's `lang/{ar,en}/validation.php`. Their `attributes` hold only `name`, `email`, `phone`, `password`, `code`. A module names its other fields in `attributes()` with literals (`'starts_at' => __('Start time')`) and translates them in its own file. No `attributes.<field>` keys.
- **Locale.** Only `App\Http\Middleware\SetLocale` chooses a request's language: the first tag of `Accept-Language` cut to two letters, then `config('app.locale')` (`ar` in a project, `en` in tests). A module never reads `users.locale` for a request; it is for what is sent outside one (`User::preferredLocale()`). The list of languages is `config('app.locales')`.
- **No plain string reaches a client:** not in `json()`, not in `withMessages()`, not as an exception message the handler shows.
- **The check** is part of `asas catalog --lint` (`engine/src/Catalog/TranslationLint.php`, codes `L_TR_*`): a missing line, an orphan line, an empty line or one equal to its key, a placeholder mismatch, a non-literal argument, one key with two Arabic lines, a plain string in `json()` or `withMessages()`. Modules not translated yet are listed in `TranslationLint::UNTRANSLATED`; **that list only shrinks**. A project has the same check as a test, `tests/Feature/TranslationsCompleteTest.php`, with its own copy of the list, except for orphan lines: there only `lang/ar.json` is checked, because a module's `ar.json` keeps its link lines when the partner is not installed. Orphan lines of a module are found by the kit lint alone.
- **Tests** run with `APP_LOCALE=en`, so a test that sends no `Accept-Language` still reads English. A module's Arabic is tested by sending `Accept-Language: ar` to one of its endpoints.

## 8. Targets: a model that other modules can report, review or attach media to

Three modules attach to any model: `reports`, `reviews` (any reviewed model) and `media` (files on any model). They work the same way, and the way is the one favorites already has (`FavoriteType` and `FavoriteTypes`), written down.

- **One interface and one registry in each capability module, same names and shape:** `ReportTarget` and `ReportTargets`, `ReviewTarget` and `ReviewTargets`, `MediaTarget` and `MediaTargets`, in the module's `Contracts/` and `Support/`. The registry has `register()`, `get($alias)`, `aliases()` and `all()`; the same class registered again replaces itself, another class under a taken alias throws. There is no shared class in core: three sessions must not wait for one another.
- **The alias is the model's morph alias (section 1):** `^[a-z0-9_]{1,40}$`, the same alias in every registry. A model with no morph alias cannot be a target.
- **A target answers five things:**
  1. `alias()`;
  2. `find(int $id): ?Model`, unscoped (soft-deleted and hidden included). Admin screens and stored rows use it, so an admin looking at hidden content is not told "not found";
  3. `visible(User $user): Builder`, what this user may see. It decides what the user can report, review or attach to. No `limit()` or `offset()`; hidden and deleted items are not in it;
  4. `label(Model $model): string`, a short name for the admin screen ("Review #12"). No secrets, no personal data beyond a name;
  5. `ownerId(Model $model): ?int`, the user answerable for it (the author, the account), or null. Content owned by a provider answers the provider's owner user, or null. A module uses it to name the reported user and to refuse reporting your own content.
  
  "May this user act on it" is `visible()` unless the capability needs more: then it declares **its own optional interface** (`HidesContent` in reports: `hide()` and `restore()`; `AcceptsMedia` in media) and checks it with `instanceof`. A shipped interface never gets a new method; a new need is a new optional interface.
- **Who registers, and where.** A model never implements a kit interface (the class would not load when the module is absent), and the owner module does not call the capability module either (it may be missing). So:
  - a model of another optional module: the **capability module** ships the target in `links/<owner module>/` (as `favorites/links/providers` does) and registers it in its provider's `boot()` when `class_exists`;
  - the user (identity, which the module depends on): the capability module registers it itself;
  - a model of the project: the project registers it in its own provider's `boot()`;
  - the owner registers its target itself only when it lists the capability module in `depends`.
- **How a request names a target:** `type` (the alias) and `id`. Only aliases in the registry are accepted; a class name or table from a request is never resolved (no `Relation::getMorphedModel`, no `class_exists` on input). An unregistered alias, an id that does not exist and one the user may not see all answer the same 404, with the same message.
- **A type that is not registered (module removed, model renamed):** a new write is refused with that 404. Rows already stored are **kept**, listed as "unavailable" with their stored type and id, never dropped, never a crash, never deleted by the module. Read stored rows only after the app has booted; a queue worker and an artisan command boot every provider.
- **When a target is deleted** the owner calls nothing. The capability module decides what to do with its own rows (reports keep the report and a short snapshot; reviews follow their own rules; media prunes its own files), and it never needs a hook in the owner.
- **Account deletion:** a capability module registers an `AccountEraser` for the rows it holds about a person, on both sides (the one who reported and the one reported), and keeps the part that is not personal (the reason, the decision).
- **Each capability module ships a fake target** in its `Testing/` folder (as `TestFavoriteType` does) and tests the five answers, the 404 for an unknown or hidden target and the unavailable row.
