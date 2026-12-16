# Plan file

One JSON file says which modules, workspace pieces and options a new project gets, and why. It is written by hand, by the web page (`asas ui`), the wizard (`asas wizard`) or an agent that read a BRD or asked questions, checked with `asas plan:check <file>`, previewed with `asas new --plan <file> --dry-run`, and installed with `asas new --plan <file>`. A person approves it before anything is installed. Save it as UTF-8 (Arabic is fine in quotes).

```json
{
  "kitPlan": 1,
  "project": "client-app",
  "client": "Client Name",
  "source": "brd",
  "brdFile": "BRD-v2.docx",
  "preset": "standard",
  "modules": [
    { "name": "payments", "reason": "BRD 4.2: \"customers pay by card or Apple Pay\"" }
  ],
  "without": [
    { "name": "sliders", "reason": "BRD has no home banners" }
  ],
  "options": {
    "payments.driver": { "value": "tap", "reason": "BRD 4.3: \"the client already has a Tap account\"" },
    "identity.signin": { "value": "phone", "reason": "BRD 5.1: \"customers sign up with a mobile number and an SMS code\"" }
  },
  "assumptions": [
    "Prices include VAT (the BRD does not say)"
  ],
  "unmet": [
    { "need": "Book a time slot with a provider", "quote": "BRD 5.1: \"...\"", "planned": null }
  ]
}
```

## Fields

| Field | Required | Meaning |
|---|---|---|
| `kitPlan` | yes | Format version. Always `1`. JSON Schema: `schema/plan.schema.json`. |
| `project` | yes | Project folder name: lowercase letters, digits and dashes (same rule as `-Name`). |
| `client` | yes | Client name, put in the docs. |
| `source` | no (warning `W_NO_SOURCE` if missing) | Where the plan came from: `brd`, `questions` or `manual`. Any other value is `E_PLAN_FIELD`. |
| `brdFile` | no | The BRD file, when `source` is `brd`: a full path or a path relative to the plan. The installer copies it into the project's `.docs/private/brd/` (local only: git ignores `.docs/private/`); not found: left out, the plan still installs. |
| `brdText` | no | Path (relative to the plan) of the BRD text made by `asas brd:text`. Quotes are copied from this file and `asas plan:quotes` checks them against it. The installer copies the text into `.docs/private/brd/` beside the document; it is never committed. |
| `quoteCheck` | no (warning `W_QUOTES_UNCHECKED` on a `brd` plan without it) | Written by `asas plan:quotes` when every quote is found: `text`, `textSha256`, `extractor`, `checked`, `found`, `unverified`, `date`. Removed when a later run fails. |
| `country` | no | The project country, lowercase ISO code. Only `sa` has data in the kit (default `sa`); it is written to `config/project.php`. |
| `preset` | yes | A file in `profiles/` (`standard` or `bare`). Its modules are the starting set of the backend. |
| `workspace` | no | What the project gets beside the backend: a file in `profiles/workspace/`. `full` (the default when the field is missing): the AI rules, skills, agents and hooks, docs, git delivery, CI and deploy. `none`: the same without the AI layer. Its pieces join the starting set, so one of them can be left out with `without`. Chosen by the person who starts the project, never from a BRD quote. |
| `modules` | yes (may be empty) | Modules (and pieces of any other kind, see [PIECE-CONVENTIONS.md](PIECE-CONVENTIONS.md)) added to the starting set. Each has `name` and a `reason` quoting the BRD or the person who decided. Modules they need are added automatically and shown as "added". |
| `without` | yes (may be empty) | Preset modules or workspace pieces left out. Each has `name` and a `reason`. Refused if a chosen module needs it; a workspace piece that needs a left-out piece goes with it (`ai-gitship` with `gitship`). A piece marked `always` (`git-core`) cannot be left out. |
| `options` | yes (may be empty) | Install options by id `module.key` (or `piece.key`). Each has `value` (one of the option's choices, or text that matches the pattern of a text option such as `git-core.production-branch`) and a `reason`. Options not listed keep their default. |
| `acknowledged` | no | Keys the client has confirmed because they carry legal or licensing weight: a module name (`wallet`) or an option id (`payments.split`). The checker refuses the plan (`E_ACK`) when it installs a legal module (also one added only because another module needs it) or turns a legal option off its default and the key is not listed here. Entries that match nothing give a warning. Which keys are legal: `"legal": true` in `module.json`, shown as `legal` in `catalog.index.json`. |
| `assumptions` | yes (may be empty) | Text lines: every guess made where the BRD was silent. Shown to the person who approves the plan and written to `docs/CUSTOM-WORK.md` of the new project. |
| `unmet` | yes (may be empty) | Needs no ready module covers. Each has `need`, `quote` from the BRD, and `planned`: `null`, or the name of a module with status `planned` in the catalog. This is the custom-work list. |
| `unverified` (on an entry of `modules`, `without`, `options` or `unmet`) | no | Why a quote cannot be matched in the BRD text (for example English words reversed inside an Arabic line by the extractor). `asas plan:quotes` skips the entry and lists it; a person checks it by hand. |

## What the checker refuses

Each problem is one line: `CODE  what is wrong. Fix: what to do`.

| Code | When |
|---|---|
| `E_PLAN_JSON` | The file is missing or is not valid JSON. |
| `E_PLAN_VERSION` | `kitPlan` is missing or not `1`. |
| `E_PLAN_FIELD` | A required field is missing or has the wrong type; an entry of `modules` or `without` has no `name`; an option has no `value`; `acknowledged` is not a list of text keys; `source` is not `brd`, `questions` or `manual`. |
| `E_PROJECT_NAME` | `project` is not kebab-case. |
| `E_PRESET` | The preset file does not exist. |
| `E_REASON` | An entry of `modules`, `without` or `options` has no reason. |
| `E_DUPLICATE` | A name appears twice, or in both `modules` and `without`. |
| `E_MODULE_UNKNOWN` | A module (or one a chosen module depends on) has no folder with a `module.json` under `modules-optional/`. `catalog.index.json` is generated from those folders for agents to read; the checker reads the folders, not the index. |
| `E_MODULE_PLANNED` | A module exists but has `"status": "planned"`: it is not built and cannot be installed. |
| `E_WITHOUT_NOT_IN_PRESET` | A `without` name is not in the preset. |
| `E_WITHOUT_NEEDED` | A `without` module is needed by a chosen module. |
| `E_CONFLICT` | Two chosen modules conflict. |
| `E_OPTION` | An option does not exist, its module is not installed, or its value is not a choice. |
| `E_COUNTRY` | `country` is not a string or names a country the kit has no data for. |
| `E_ACK` | The plan installs a module marked `legal`, or turns a `legal` option off its default, and its key is not in `acknowledged`. `asas new --plan` refuses the same way, also with `--dry-run`. |
| `E_UNMET` | An `unmet` entry lacks `need` or `quote`, or `planned` names no planned module. |
| `E_WORKSPACE` | `workspace` names no file in `profiles/workspace/`. |

Warnings do not block: `W_IRREVERSIBLE` (an option that cannot be changed after the first deploy is not at its default), `W_NO_SOURCE`, `W_PUSH_NO_DEVICES` (`notifications.push=fcm` without the `devices` module), `W_ACK_UNUSED` (an `acknowledged` entry matches no legal module or option turned on), `W_QUOTES_UNCHECKED` (`source` is `brd` and the plan has no `quoteCheck`: run `asas plan:quotes`), `W_CODE_SIGNIN_REDUNDANT` (`identity.signup=code` with `identity.code-signin=on`), `W_ADMIN_CODE_NO_SMS` (`identity.admin-login=code` with a log or fake SMS driver), `W_PHONE_COUNTRIES_TAQNYAT` (`identity.phone-countries` beyond 966 with the Taqnyat driver), and `W_NO_MARKETPLACE_MONEY` (`providers` with `bookings.payment=online` and `payments.split=off`: the platform takes the whole payment and records no provider earning and no commission; turning split on is a legal option the client must acknowledge, so the checker only warns).

## Quote check (brd plans)

`asas plan:quotes <file>` checks that the text in double quotes in each reason and unmet quote is in the BRD text (`brdText`). It runs while the plan is written; the installer never runs it. Match: diacritics, tatweel, alef forms, ى/ي, ة/ه, Arabic-Indic digits, case, punctuation and line breaks do not matter; words must be whole. A quote has at least 3 words; `...` splits it into pieces of at least 2 words, in order and within 300 characters of each other. Codes: `Q_MISSING` (not in the text), `Q_SHORT`, `Q_ORDER` (pieces out of order or far apart), `Q_NONE` (a module, option or unmet entry quotes nothing), `Q_TEXT`, `Q_PLAN`. Exit 0 writes `quoteCheck` into the plan.
