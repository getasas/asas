# Approvals module (`kit/approvals` 0.2.0)

One-step approval of proposed changes to any record: a provider's profile, a product, a price. The change waits in `approval_requests` with its proposed values; **approve** writes them to the live record, **reject** leaves the live record unchanged and keeps a reason. A service and contract, plus (0.2) an admin API and an inbox notification to the staff who hold the permission.

## Install

`asas new <name> --module approvals` or `asas add approvals`, then `php artisan migrate`.

## Make a model approvable

```php
use Modules\Approvals\Concerns\RequiresApproval;
use Modules\Approvals\Contracts\Approvable;

class Product extends Model implements Approvable
{
    use RequiresApproval; // applyApproved() = forceFill + save; approvalRequests(), pendingApproval()

    public function approvableFields(): array
    {
        return ['name', 'description', 'price']; // anything else is refused at submit
    }
}
```

Give the model a morph alias in its own module's provider (`Relation::morphMap(['product' => Product::class])`, see docs/MODULE-CONVENTIONS.md): `approval_requests.approvable_type` stores it. Override `applyApproved()` when approving must do more than set attributes (files, related rows); it runs inside the approval's transaction.

## Use

```php
$approvals = app(\Modules\Approvals\Approvals::class);

$request = $approvals->submit($product, ['price' => 15000], by: $providerUser); // live record unchanged
$approvals->approve($request, by: $admin);                                       // live record updated
$approvals->reject($request, 'Price is out of range', ['price'], by: $admin);    // live record unchanged
```

Rules:

- One pending request per record (`ApprovalPending`, 409). Decide it before proposing another.
- A request is decided once (`AlreadyDecided`, 409).
- Approving is refused if a proposed field changed on the live record after submission (`StaleApproval`, 409, `context.fields`): the reviewer would overwrite a value they never saw. Reject it and let the owner propose again.
- A rejection needs a reason; `rejected_fields` (optional) names the proposed fields the reviewer objects to, so an app can highlight them.
- Who may submit and who may decide is the caller's job (routes, policies, `rbac.auto`). The service records `submitted_by` and `decided_by` (any model) and `decided_at`.
- `ApprovalSubmitted` and `ApprovalDecided` dispatch after commit: hang an admin inbox count or a notification on them.

## Admin API and inbox (0.2)

With the admin module installed, routes load under `/api/v1/admin` with `rbac.auto`; the route name is the permission (`permissions:sync` creates them):

| Route | Name | Does |
|---|---|---|
| `GET /approvals` | `admin.approvals.index` | Pending by default; `status` (`pending`, `approved`, `rejected`, `all`), `type` (morph alias), `submitted_by_id`, `per_page`. Oldest first. |
| `GET /approvals/{approval}` | `admin.approvals.show` | `changes`: each proposed field with `proposed`, `original` (live value at submission), `live` (now) and `stale`. |
| `POST /approvals/{approval}/approve` | `admin.approvals.approve` | Writes the proposed values. 409 if already decided or stale. |
| `POST /approvals/{approval}/reject` | `admin.approvals.reject` | `reason` required; `rejected_fields` must be proposed fields. |

**Inbox.** On submit, the staff who hold `admin.approvals.index` (`PermissionHolders`, identity 0.4.0) get a database notification (notifications module, scenario `approval_submitted`). When **no staff holds the permission** (a fresh project), the super admins are told instead, so a new request is never unseen (approvals 0.2.1). Super admins pass every check but are not notified otherwise unless the install option `notify-super-admins` is `on` (`APPROVALS_NOTIFY_SUPER_ADMINS`), so one inbox does not reach all of them. Without identity or notifications nothing is sent and the pending list is the inbox. The listener never fails a submit.

A different module lists its own approvals under its own routes by calling the same `Approvals` service; these routes are the generic inbox across all record types.

## Not in 0.2

Multi-step approval chains, auto-approve rules, editing a pending request (reject and resubmit instead), notifying the submitter of the decision (listen to `ApprovalDecided`).

## Tests

`modules/Approvals/tests`: sqlite for the service and the admin API. `ApprovalsConcurrencyTest` needs MySQL (two or more admins deciding one request at once: exactly one wins, the live record matches) and uses the ledger's `RunsParallelWorkers`; it is **skipped on sqlite, and a skip is not a pass**. Run it on an empty test database (it deletes rows): `php vendor/bin/phpunit -c phpunit.mysql.xml --filter=ApprovalsConcurrencyTest`.
