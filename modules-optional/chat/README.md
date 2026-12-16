# Chat module (`kit/chat` 0.3.0)

A **conversation about one record**: a booking, an order, a ticket, any model. The customer and the provider's team talk inside it. There is **no realtime**: the app polls with a cursor (see Poll), and a new message sends a notification. Depends on **identity** only. Notifications, audit and bookings are optional integrations.

Out of scope: sockets, voice and video, group chats that are not tied to a record, a word filter.

## Install

```powershell
asas add chat --project <path>
asas add chat --project <path> --option chat.notify=preview --option chat.close-after-hours=0
```

Then `php artisan migrate` and `php artisan permissions:sync` (the admin permissions `admin.chat.threads.index|messages`, `admin.chat.messages.hide|unhide`). With **bookings** installed (before or after), the kit copies `links/bookings/` into the module and a booking becomes a chat record at once. Another module's record: see "Make a record chat-able".

## Options

All can be changed later (`reversible`); none has legal weight.

| Option | Values | Env | Meaning |
|---|---|---|---|
| `notify` | `private` (default), `preview`, `off` | `CHAT_NOTIFY` | The new-message notification says only "New message on Booking #12" (`private`: the text never leaves the app), or adds the first 80 characters (`preview`), or nothing is sent (`off`). Needs notifications; without it nothing is sent. |
| `edit-window-minutes` | `15` (default), `0`, `5`, `60` | `CHAT_EDIT_WINDOW_MINUTES` | Minutes after sending in which the sender may edit or delete the message. **`0` means messages can be neither edited nor deleted.** |
| `close-after-hours` | `72` (default), `0`, `24`, `168` | `CHAT_CLOSE_AFTER_HOURS` | Hours after the record ends when the conversation turns read-only. **`0` means it never closes.** |
| `attachments` | `on` (default), `off` | `CHAT_ATTACHMENTS` | Images and PDF files, up to 5 per message, uploaded first through the Media module. |
| `rate-limit-per-minute` | `30` (default), `10`, `60` | `CHAT_RATE_LIMIT_PER_MINUTE` | Messages one person may send per minute; more is 429 with `retry_after` seconds. |

Constants in `config/chat.php`: text up to 2000 characters, 5 attachments, 50 messages per poll, one notification per thread per person until they mark it read or 30 minutes pass.

## Who may see a conversation

The record's module decides, **on every request**, and chat stores nothing about it: a member removed from the provider loses the conversation at once, and a member added later reads the whole history (the messages keep the sender's name and side). Anyone else gets **404 `CHAT_NOT_FOUND`**, the same as a record that does not exist, so a conversation is never revealed. Admin staff read any thread and hide messages by permission; they do not write in it.

For bookings: the customer (`customer`) and every current member of the booking's provider (`provider`). A booking that is `awaiting_payment` has no chat yet. The conversation closes `close-after-hours` after the booking is completed, cancelled, rejected or no-show; it is computed live, so a record that reopens reopens it. A closed conversation can be read and marked read, not written to (403 `CHAT_THREAD_CLOSED`).

## Client API

`{type}` is the record's morph alias (`booking`), `{id}` its id. All under `/api/v1/client/chat`, for every logged-in user. Money, times: UTC ISO 8601.

| Call | Does |
|---|---|
| `GET threads?record_type=&per_page=` | My conversations that have at least one message, newest activity first, with `unread` each (no record details: the app knows its records). |
| `GET unread` | `{unread, server_time}`: one number for the app badge, cheap to poll. |
| `GET {type}/{id}` | The record's conversation (created on first open): `label`, `my_side`, `closed`, `closes_at`, `unread`, `can_edit_for` (minutes), `attachments` (on or off). |
| `GET {type}/{id}/messages` | The poll, below. |
| `POST {type}/{id}/messages` | `body` (up to 2000 characters) and/or `attachments` (array of Media `hash`, up to 5). 201 with the message. |
| `PUT {type}/{id}/messages/{message}` | `body`. Own message inside the edit window, not deleted or hidden. |
| `DELETE {type}/{id}/messages/{message}` | Own message inside the window. The row stays; clients see no text and no files. |
| `POST {type}/{id}/read` | `message_id` optional (default: everything so far). Returns the `unread` left. The pointer never moves back; your own messages and deleted or hidden ones are never unread. |

A message: `id`, `thread_id`, `sender {id, name, side}`, `mine`, `body`, `attachments [{hash, url, name, mime_type, size}]`, `edited`, `deleted`, `hidden`, `created_at`, `updated_at`. A deleted or hidden message has `body: null` and no attachments but keeps its id, so cursors stay consistent.

Errors carry `data.error_code`: `CHAT_NOT_FOUND` 404, `CHAT_THREAD_CLOSED` 403, `CHAT_EDIT_WINDOW_CLOSED` 403, `CHAT_NOT_YOUR_MESSAGE` 403, `CHAT_EMPTY_MESSAGE` 422, `CHAT_BAD_ATTACHMENT` 422, `CHAT_ATTACHMENTS_OFF` 422, `CHAT_RATE_LIMITED` 429.

### Poll

`GET {type}/{id}/messages` answers `{messages, has_more, server_time}`, oldest first, at most 50 (`limit` lowers it). Message ids grow in time order, so an id is a cursor. Pick one mode:

| Parameter | Returns |
|---|---|
| none | the latest page |
| `before_id=N` | the page before message N (history, scrolling up) |
| `after_id=N` | what is new since N (an empty list is a normal answer) |
| `updated_since=<time>` | every message **created, edited, deleted or hidden** since that time |

An edit or a delete changes an old message, which `after_id` never returns again. A client that must show edits and deletions polls with `updated_since` (it is a superset of `after_id`): keep the `server_time` of the last answer and send it next; a message that arrives twice is the same id, so replace it. Poll every few seconds while a conversation is open and `GET unread` less often for the badge. Message attachments come back as `hash`: upload the file first (the Media module's upload as the same user), then send the hash. A hash is accepted only if it is the sender's own upload, not attached anywhere, an image or a PDF; a file is attached once.

## Admin API

Under `/api/v1/admin/chat` with the permission named by the route (`rbac.auto`): `GET threads` (filters `record_type`, `record_id`, `per_page`), `GET threads/{thread}/messages` (the same poll parameters; deleted and hidden messages show their text, with `hidden_reason`), `POST messages/{message}/hide` (`reason` required), `POST messages/{message}/unhide`. Hiding and showing are written to the audit log when the audit module is installed. The participants see a hidden message as `hidden`, without text or files.

## Notifications

With the notifications module, the other participants get an inbox message (and a push when notifications push is on) with `scenario: chat_message` and `meta {thread_id, record_type, record_id}`. **At most one per thread per person until that person marks the thread read** (or 30 minutes pass), so a busy conversation does not flood a phone and a quiet one still reaches it. The sender is never notified.

## Make a record chat-able

In the record's module, implement `Modules\Chat\Contracts\ChatRecord` (five small methods: `find`, `participants` as `user id => side`, `recordsFor(user)` as a query on the record's model, `closedAt`, `label`) and register it in the module's provider **after** registering its morph alias: `Chat::register('order', OrderChat::class)`. `recordsFor` must agree with `participants`: it is how "my conversations" is one query instead of one record load per thread. Without the link file the record is simply not chat-able (404). The booking link `links/bookings/src/Links/BookingLink.php` is the example.

## Hooks around sending

Two small hooks let another module act on a send, with no effect when none is registered: `Chat::guardSend('name', fn (User $sender, array $participants, string $type, int $recordId) => ...)` may throw `ChatException::refused()` to stop a message (a neutral 403 that never says why), and `Chat::filterRecipients('name', fn (User $sender, array $recipients, string $type, int $recordId) => $kept)` narrows who is notified. Registered under a name: a second registration replaces the first. The reports module uses them for blocking: `$participants` is `user id => side`. For blocking, a message is written to the other side: it is refused only when the sender has a block with everyone on the other side (everyone else when all are on one side), and blocked people are left out of the notification; see the reports README.

## Tests

`modules-optional/chat/tests` run in a project with the module installed (the booking link test needs bookings):

```powershell
php artisan test --filter=ChatTest               # rules on a fixture record (no other module)
php artisan test --filter=BookingChatLinkTest    # needs bookings
```

Notification tests skip without the notifications module and the admin tests without admin; a skip is not a pass. Not covered by a test: two people creating the first message of a thread at the same moment (the unique key plus a retry handles it; no MySQL race test was written).

## Limits

The list of conversations does not carry the record's label (it would need one record load per row): the app already holds the booking or order. Unread starts at zero messages read for a person who joins late, so a new member of a provider sees the whole history as unread. No typing indicator, no "seen by" (a team shares the thread, so "read" is per person), no message search, no reactions.
