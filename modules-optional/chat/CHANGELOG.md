# Changelog

## 0.3.1

Migration file re-dated into the past, same order among all modules: `2026_12_16_000500` (create_chat_tables, was `2026_12_23_000100`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

## 0.3.0

Two hooks other modules can use around sending (2026-12-15). With none registered chat behaves exactly as before. The reports module uses them to stop messages between users where one blocked the other; chat itself knows nothing about blocking.

- `Chat::guardSend($name, $closure)`: runs before a message is stored, also the first message of a thread. The closure gets the sender, the participants (`user id => side`), the record type and id, and may throw `ChatException::refused()` (403 `CHAT_SEND_REFUSED`, "This message could not be sent."; it never says why).
- `Chat::filterRecipients($name, $closure)`: after a message is sent, narrows who is notified. It does not change who can read the thread.
- Hooks are registered under a name, so registering twice replaces. `Chat::flushHooks()` clears them (tests).
- Not an upgrade problem: no migration, no option, no route. Test: `ChatHooksTest`.


## 0.2.0

Messages in Arabic and English (2026-12-14; `docs/MODULE-CONVENTIONS.md` section 7).

- Every message of the module, the bookings link's record label included, has its Arabic line in `lang/ar.json` (loaded by `ModuleServiceProvider`); the language follows `Accept-Language`.
- The send, edit and hide requests name their fields (`body`, `attachments`, `reason`), so validation errors read the field name in the request language.
- Test: `ChatArabicTest`.

## 0.1.1

- Fix (tests only): on MySQL the first chat test of a run failed with error 1412 "Table definition has changed", because the fixture table was made after the test transaction had read the database. `bootChat()` now makes it first (`ChatTestRecord::ensureTable()`).

## 0.1.0

- First version. A conversation per record (a booking, an order, any model) between the customer and the provider's team, with the record's module deciding who takes part (`ChatRecord` contract, `Chat::register`). Messages with attachments through Media, a read pointer per person, unread counts, edit and delete window, a poll by `after_id`, `before_id` or `updated_since`, closing after the record ends, a new-message notification (private by default, at most one per thread until read), a rate limit, admin list, read and hide. Link with bookings in `links/bookings/`.
