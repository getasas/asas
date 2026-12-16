---
description: Every API message in Arabic and English; how the language of a request is chosen; one pattern for translatable content
paths:
  - "backend/app/**"
  - "backend/modules/**"
  - "backend/lang/**"
  - "backend/bootstrap/app.php"
---

# Messages and translations

The API answers in Arabic and English. The list of languages is `locales` in `backend/config/app.php`.

## Messages

- Write every message a client can read as `__('English sentence')`. The English sentence is the key. There is no `en.json` and no `messages.*` file.
- **Add the Arabic line in the same commit**, in the `ar.json` of the code's owner:

  | Where the code is | Its Arabic file |
  |---|---|
  | `backend/app/`, `backend/bootstrap/app.php` (the project's own code) | `backend/lang/ar.json` |
  | A kit module copied into `backend/app/` | `backend/lang/modules/<module>/ar.json` |
  | `backend/modules/<Name>/` | `backend/modules/<Name>/lang/ar.json` |

- The argument is one plain single-quoted string. Values go in `:placeholders`: `__('Wait :seconds seconds.', ['seconds' => $s])`. Never `__("Wait {$s} seconds")`, never `__($x ? 'Phone' : 'Email')`, never two pieces glued with `.`. For a choice, use `match` with one full sentence per case.
- The Arabic line keeps the same `:placeholders`. Write natural Arabic for the whole sentence, not word for word.
- Never pass a plain string to `json()` or to `ValidationException::withMessages()`. Wrap it in `__()`.
- Do not write the same English sentence with two different Arabic lines in two files: one of them wins by chance.
- Remove the Arabic line when the message is removed. The check does not find a left-over line in a module's `ar.json`: a module also keeps there the lines of code that comes only with a linked module.

## Validation

- Rule messages come from `backend/lang/ar/validation.php` and `backend/lang/en/validation.php`. Keep the two files with the same keys.
- Their `attributes` list holds only `name`, `email`, `phone`, `password` and `code`. Name any other field in the form request's `attributes()` with a literal, `'starts_at' => __('Start time')`, and add its Arabic line like any message.

## The language of a request

- Only `backend/app/Http/Middleware/SetLocale.php` chooses it: the first tag of `Accept-Language`, cut to two letters (`en-US` is `en`), when it is in `locales`; otherwise `APP_LOCALE` (Arabic by default).
- Do not call `app()->setLocale()` anywhere else for a request.
- A user's saved locale is not read for a request. It is the language of what is sent outside a request: mail, SMS, push and queued notifications (the user model's `preferredLocale()`).
- Tests run with `APP_LOCALE=en` (`backend/phpunit.xml`), so a test that sends no `Accept-Language` reads English. A test about Arabic sends the header.

## The check

`backend/tests/Feature/TranslationsCompleteTest.php` fails when a message has no Arabic line, a line is empty or equal to its key, placeholders differ, `__()` gets something else than a plain string, a line of `backend/lang/ar.json` is used by no code, or a plain string goes to `json()` or `withMessages()`. Run it after adding or changing messages:

```
php artisan test --filter=TranslationsCompleteTest
```

It skips the code of kit modules that are not translated yet (the list at the top of the test). Never add a name to that list.

## Translatable content (data, not messages)

- Translatable content uses a `{table}_translations` table (one row per locale). No JSON-by-default, no per-language columns, no polymorphic key-value store.
- Adding a language must need only config and translation files, not a schema change.
- Responses: list and show return the resolved scalars (`name`). Show also returns `{key}_trans` maps (`{ "ar": ..., "en": ... }`).
- Writes accept `*_trans` maps (`name_trans.ar`); validate every required locale.
- Factories and seeders fill every supported locale. Test the fallback and the response shapes.
- User-generated content is stored as written, not translated.
