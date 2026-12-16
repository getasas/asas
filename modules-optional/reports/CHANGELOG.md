# Changelog

## 0.1.1

Migration file re-dated into the past, same order among all modules: `2026_12_16_002500` (create_reports_tables, was `2027_01_22_000100`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

## 0.1.0

First version (2026-12-15): reporting content and blocking users. It is moderation, not statistics (dashboard-stats and exports are the "reports" of a BRD).

- A signed-in user reports any registered model (the user, plus what links and projects register: a chat message, a review, a project's own model) with a reason from a list and an optional note. The same user reporting the same open item again gets the report they already made. Your own content, an unknown type, a missing item and a hidden item are refused (the last three with the same 404).
- An admin queue with filters, a detail with the reported content (as it is now and as it was), and a decision: dismissed, or action taken, with a note, recorded with who and when. Every open report on the same item is decided together. Hiding goes only through the target's own `HidesContent`; a failed hide records nothing.
- Options: `auto-hide-after` (off, 3, 5, 10 different people; off by default) and `limit-per-day` (10, 20, 50; 20 by default).
- Blocking: block, unblock, list; `Modules\Reports\Blocks::between($a, $b)` and `Blocks::among($id, $ids)` for other modules. Always on with the module. A person can make 30 new blocks a day (`reports.blocks_per_day`, lifting a block does not reset it); the answers show no more about the other person than the id and a first name.
- Account deletion: blocks in both directions go; what the person reported keeps its reason and loses the note; the evidence about a deleted user is cleared.
- Links: `chat` (reportable messages, hidden through chat; a block stops new messages through chat's `Chat::guardSend` and `Chat::filterRecipients`, which need chat 0.3.0) and `reviews` (reportable reviews, hidden through reviews).
- Tests: `ReportsTest`, `ReportsAdminTest`, `BlocksTest`, `ReportsArabicTest`, and the link tests under `links/`.
