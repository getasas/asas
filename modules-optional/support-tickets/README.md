# Support tickets module (`kit/support-tickets` 0.1.0)

A signed-in user asks the **platform's support team** for help and gets answers in a thread. It is user to support only: a conversation between two users is not a ticket. There is **no realtime**: the app reads the ticket again, and a notification says when to. Depends on **identity** only; notifications and bookings are optional integrations.

Out of scope: tickets opened by staff for a user, tickets shared by a team, response-time targets, default assignees per category, replies by email, an unread marker (the status `answered` says support replied).

## Install

```bash
asas add support-tickets --project <project folder>   # or run it inside the project
```

Then `php artisan migrate`, `php artisan db:seed` (adds one category, "General", when there is none) and `php artisan permissions:sync`. The daily auto-close needs the scheduler (`schedule:run`) on the server.

## Statuses

| Status | Meaning |
|---|---|
| `open` | Waiting for support: a new ticket, or the user replied. |
| `answered` | Support replied: waiting for the user. |
| `closed` | Closed by the user, by staff, or by itself. |

A user's reply to a closed ticket opens it again while `reopen-days` allows it; after that it is `422 TICKET_CLOSED` and the user opens a new ticket. `can_reply` in the answer says which.

## Options

Both can be changed later (`reversible`); neither has legal weight.

| Option | Values | Env | Meaning |
|---|---|---|---|
| `reopen-days` | `7` (default), `30`, `always` | `SUPPORT_TICKETS_REOPEN_DAYS` | Days after closing in which the user's reply opens the ticket again. |
| `auto-close-days` | `7` (default), `0`, `3`, `14` | `SUPPORT_TICKETS_AUTO_CLOSE_DAYS` | An `answered` ticket closes this many days after support's last reply when the user wrote nothing. **`0` means never.** |

Constants in `config/support-tickets.php`: 10 tickets not closed per user, 10 messages a minute per user, 5 attachments per message, 5000 characters per message.

## Who does what

- A user sees and answers **their own** tickets only. Another user's ticket is `404`, the same as one that does not exist.
- Admin routes need their permission (route name). Staff **cannot read or handle a ticket they opened themselves** (`403 TICKET_OWN`).
- A new ticket, and a user's reply on an unassigned one, goes to the staff holding `admin.support-tickets.reply`; if nobody holds it, to the super admins. A user's reply on an assigned ticket goes to the assignee.
- Priority (`low`, `normal`, `high`) and internal notes are staff only and are never in a client answer. The user sees every staff reply as "Support".

## Client endpoints (`/api/v1/client`)

`support-tickets/form` (categories, record types, limits), list (`?status=`), open, read, reply, close. Open: `subject`, `category_id`, `message`, optional `attachments[]`, `record_type` with `record_id`, and `client_token` so that a repeated request does not make a second ticket. Reply: `message` and/or `attachments[]`, optional `client_token`.

Attachments are uploaded first through the Media module; a message takes the hashes of the sender's own unused uploads.

## Admin endpoints (`/api/v1/admin`)

Inbox `support-tickets` with `status`, `priority`, `category_id`, `assignee` (`me`, `none` or an id), `user_id`, `record_type`, `record_id`, `search` (subject or reference), and a count per status. Then: assignees, read (messages and notes), update (`priority`, `category_id`), reply, note, assign (`assignee_id`, `null` to unassign), close, reopen. `support-ticket-categories` manages the categories; one in use cannot be deleted, switch it off (`is_active`).

## Point a ticket at your own record

Implement `Modules\SupportTickets\Contracts\TicketSubject` (`accessible($userId, $id)`, `label($id)`) and register it in a provider:

```php
SupportTickets::register('order', OrderTicketSubject::class);
```

`accessible` must answer false for a record that is not the user's. With **bookings** installed (before or after), `links/bookings/` adds `record_type=booking` for the customer and the provider's team.

## Notifications

With the notifications module: `support_ticket_new`, `support_ticket_reply` (to staff), `support_ticket_answered`, `support_ticket_closed` (to the user). The text and `meta` carry the reference and the ticket id only, never the subject or a message.

## Things to know

- **Attachment URLs are public** to anyone who holds them (the shell's public disk). Do not ask users for identity documents here without private storage.
- Deleting an account deletes the user's tickets, messages, notes and files.
- A suspended user cannot sign in, so cannot open a ticket; give them another way in (a contact form, if the project has one).

## Tests

`Modules\SupportTickets\Testing\SupportTicketsHelpers` boots a project for tests; `FakeTicketSubject` stands in for a record. Run with `php artisan test --filter=SupportTickets`.
