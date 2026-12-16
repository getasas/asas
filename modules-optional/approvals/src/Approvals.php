<?php

declare(strict_types=1);

namespace Modules\Approvals;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Approvals\Contracts\Approvable;
use Modules\Approvals\Events\ApprovalDecided;
use Modules\Approvals\Events\ApprovalSubmitted;
use Modules\Approvals\Exceptions\AlreadyDecided;
use Modules\Approvals\Exceptions\ApprovalPending;
use Modules\Approvals\Exceptions\StaleApproval;
use Modules\Approvals\Models\ApprovalRequest;

/**
 * One-step approval. submit() stores the proposed values and leaves the live record alone;
 * approve() writes them to the live record; reject() leaves it unchanged and keeps a reason.
 * One pending request per record. Who may submit or decide is the caller's job (routes, policies).
 */
class Approvals
{
    /**
     * @param  array<string, mixed>  $values  field => proposed value, fields from approvableFields() only
     *
     * @throws ApprovalPending when the record already has a pending request
     */
    public function submit(Model&Approvable $record, array $values, ?Model $by = null): ApprovalRequest
    {
        if (! $record->exists) {
            throw new InvalidArgumentException('Only a saved record can have a change proposed.');
        }

        if ($values === []) {
            throw new InvalidArgumentException('A request must propose at least one field.');
        }

        $unknown = array_diff(array_keys($values), $record->approvableFields());

        if ($unknown !== []) {
            throw new InvalidArgumentException('Not approvable: '.implode(', ', $unknown).'.');
        }

        $original = [];

        foreach (array_keys($values) as $field) {
            $original[$field] = $record->getRawOriginal($field); // as stored, so casts (dates, json) compare cleanly
        }

        try {
            $request = DB::transaction(fn (): ApprovalRequest => ApprovalRequest::query()->forceCreate([
                'approvable_type'   => $record->getMorphClass(),
                'approvable_id'     => $record->getKey(),
                'proposed'          => $values,
                'original'          => $original,
                'status'            => ApprovalRequest::PENDING,
                'pending_key'       => $record->getMorphClass().'|'.$record->getKey(),
                'submitted_by_type' => $by?->getMorphClass(),
                'submitted_by_id'   => $by?->getKey(),
            ]));
        } catch (UniqueConstraintViolationException) {
            throw new ApprovalPending;
        }

        event(new ApprovalSubmitted($request));

        return $request;
    }

    /**
     * Writes the proposed values to the live record, in one transaction with the decision.
     *
     * @throws AlreadyDecided when the request is not pending
     * @throws StaleApproval when a proposed field changed on the live record since submission
     */
    public function approve(ApprovalRequest $request, ?Model $by = null): ApprovalRequest
    {
        return $this->decide($request, function (ApprovalRequest $locked) use ($by): void {
            $record = $locked->approvable;

            if (! $record instanceof Approvable) {
                throw new InvalidArgumentException('The record is gone or does not implement Approvable.');
            }

            $record = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $stale  = $this->staleFields($locked, $record);

            if ($stale !== []) {
                throw new StaleApproval($stale);
            }

            $record->applyApproved($locked->proposed);

            $this->close($locked, ApprovalRequest::APPROVED, $by);
        });
    }

    /**
     * Closes the request and leaves the live record unchanged.
     *
     * @param  list<string>  $rejectedFields  the proposed fields the reviewer objects to (empty: the whole request)
     *
     * @throws AlreadyDecided when the request is not pending
     */
    public function reject(ApprovalRequest $request, string $reason, array $rejectedFields = [], ?Model $by = null): ApprovalRequest
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A rejection needs a reason.');
        }

        $unknown = array_diff($rejectedFields, array_keys($request->proposed));

        if ($unknown !== []) {
            throw new InvalidArgumentException('Not in the request: '.implode(', ', $unknown).'.');
        }

        return $this->decide($request, function (ApprovalRequest $locked) use ($reason, $rejectedFields, $by): void {
            $locked->forceFill(['reason' => $reason, 'rejected_fields' => $rejectedFields === [] ? null : array_values($rejectedFields)]);

            $this->close($locked, ApprovalRequest::REJECTED, $by);
        });
    }

    /**
     * The proposed fields whose live value changed since the request was made (approving would overwrite a value
     * the reviewer never saw). $live defaults to the request's record, read now.
     *
     * @return list<string>
     */
    public function staleFields(ApprovalRequest $request, ?Model $live = null): array
    {
        $live ??= $request->approvable;
        $stale = [];

        if ($live === null) {
            return array_keys($request->original);
        }

        foreach ($request->original as $field => $value) {
            if ($this->differs($live->getRawOriginal($field), $value)) {
                $stale[] = $field;
            }
        }

        return $stale;
    }

    /** @param  callable(ApprovalRequest): void  $decision */
    private function decide(ApprovalRequest $request, callable $decision): ApprovalRequest
    {
        $decided = DB::transaction(function () use ($request, $decision): ApprovalRequest {
            $locked = ApprovalRequest::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw new AlreadyDecided;
            }

            $decision($locked);

            return $locked;
        });

        event(new ApprovalDecided($decided));

        return $decided;
    }

    private function close(ApprovalRequest $request, string $status, ?Model $by): void
    {
        $request->forceFill([
            'status'          => $status,
            'pending_key'     => null,
            'decided_by_type' => $by?->getMorphClass(),
            'decided_by_id'   => $by?->getKey(),
            'decided_at'      => now(),
        ])->save();
    }

    /** Raw values: drivers return "10" or 10 for the same column, so scalars compare by their string form. */
    private function differs(mixed $live, mixed $original): bool
    {
        if (is_scalar($live) && is_scalar($original)) {
            return (string) $live !== (string) $original;
        }

        return $live != $original;
    }
}
