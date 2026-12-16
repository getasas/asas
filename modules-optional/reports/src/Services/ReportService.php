<?php

declare(strict_types=1);

namespace Modules\Reports\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Reports\Contracts\HidesContent;
use Modules\Reports\Contracts\PresentsReportedContent;
use Modules\Reports\Contracts\ReportTarget;
use Modules\Reports\Exceptions\ReportException;
use Modules\Reports\Models\Report;
use Modules\Reports\Support\ReportTargets;

/** All of the reports rules: making a report, deciding it, hiding and restoring through the target's owner. */
class ReportService
{
    /**
     * A user reports a target they may see. The same user reporting the same target again while it is open gets the
     * report they already made (nothing new is stored).
     *
     * @return array{0: Report, 1: bool} the report and whether it is new
     */
    public function report(User $user, string $type, int $id, string $reason, ?string $note): array
    {
        $target = ReportTargets::get($type);
        $model  = $target === null ? null : (clone $target->visible($user))->whereKey($id)->first();

        if ($target === null || $model === null) {
            throw ReportException::targetNotFound();
        }

        $owner = $target->ownerId($model);

        if ($owner !== null && $owner === (int) $user->getKey()) {
            throw ReportException::ownContent();
        }

        $key = Report::openKey((int) $user->getKey(), $type, $id);

        if ($existing = Report::query()->where('open_key', $key)->first()) {
            return [$existing, false];
        }

        $this->throttle($user);

        $report = new Report;
        $report->forceFill([
            'reporter_id'      => $user->getKey(),
            'target_type'      => $type,
            'target_id'        => $id,
            'reported_user_id' => $owner,
            'reason'           => $reason,
            'note'             => $note === null || trim($note) === '' ? null : trim($note),
            'target_label'     => mb_substr($target->label($model), 0, 190),
            'snapshot'         => $target instanceof PresentsReportedContent ? $target->content($model) : null,
            'status'           => Report::OPEN,
            'open_key'         => $key,
        ]);

        try {
            $report->save();
        } catch (UniqueConstraintViolationException) {
            // Two requests together: the other one made the report.
            return [Report::query()->where('open_key', $key)->firstOrFail(), false];
        }

        $this->autoHide($target, $model, $type, $id);

        return [$report->refresh(), true];
    }

    /**
     * An admin decides a report: `dismissed`, or `actioned` (action was taken). Every open report on the same target is
     * decided with it. `$hide` says whether the content must be hidden afterwards (only `actioned`, and only when the
     * target's owner registered a way to hide); a dismissal brings back what reports hid by itself. All in one
     * transaction: when the owner's hide throws, nothing is recorded.
     */
    public function decide(Report $report, User $admin, string $decision, ?string $note, ?bool $hide): Report
    {
        return DB::transaction(function () use ($report, $admin, $decision, $note, $hide): Report {
            $fresh = Report::query()->lockForUpdate()->findOrFail($report->getKey());

            if (! $fresh->isOpen()) {
                throw ReportException::alreadyDecided();
            }

            $target = ReportTargets::get($fresh->target_type);
            $model  = $target?->find((int) $fresh->target_id);
            $open   = Report::query()->where('target_type', $fresh->target_type)->where('target_id', $fresh->target_id)->where('status', Report::OPEN);
            $hidden = (clone $open)->whereNotNull('content_hidden_at')->exists();

            $wantHidden = $decision === Report::ACTIONED && ($hide ?? ($target instanceof HidesContent && $model !== null));

            if ($wantHidden && (! $target instanceof HidesContent || $model === null)) {
                throw $model === null ? ReportException::unavailable() : ReportException::cannotHide();
            }

            if ($target instanceof HidesContent && $model !== null) {
                if ($wantHidden && ! $hidden) {
                    $target->hide($model, $admin, $note);
                } elseif (! $wantHidden && $hidden) {
                    $target->restore($model);
                }
            }

            (clone $open)->update([
                'status'            => $decision,
                'open_key'          => null,
                'decided_by'        => $admin->getKey(),
                'decided_at'        => now(),
                'decision_note'     => $note === null || trim($note) === '' ? null : trim($note),
                'content_hidden_at' => $wantHidden ? ($fresh->content_hidden_at ?? now()) : null,
                'auto_hidden'       => false,
                'updated_at'        => now(),
            ]);

            return $fresh->refresh();
        });
    }

    /** An admin brings back content hidden through a decided report (decided `actioned` with a hide). */
    public function restoreContent(Report $report): Report
    {
        return DB::transaction(function () use ($report): Report {
            $fresh = Report::query()->lockForUpdate()->findOrFail($report->getKey());

            if ($fresh->content_hidden_at === null) {
                throw ReportException::notHidden();
            }

            $target = ReportTargets::get($fresh->target_type);
            $model  = $target?->find((int) $fresh->target_id);

            if (! $target instanceof HidesContent || $model === null) {
                throw ReportException::unavailable();
            }

            $target->restore($model);

            Report::query()->where('target_type', $fresh->target_type)->where('target_id', $fresh->target_id)->whereNotNull('content_hidden_at')
                ->update(['content_hidden_at' => null, 'auto_hidden' => false, 'updated_at' => now()]);

            return $fresh->refresh();
        });
    }

    /** The target the stored report names, if its type is registered and the model still exists. */
    public function targetOf(Report $report): ?Model
    {
        return ReportTargets::get($report->target_type)?->find((int) $report->target_id);
    }

    public function targetType(Report $report): ?ReportTarget
    {
        return ReportTargets::get($report->target_type);
    }

    /** Account deletion: what the person reported keeps its reason, loses the note; what was reported about them loses the evidence. */
    public function eraseUser(User $user): void
    {
        Report::query()->where('reporter_id', $user->getKey())->update(['reporter_id' => null, 'note' => null]);
        Report::query()->where('reported_user_id', $user->getKey())->update(['snapshot' => null, 'target_label' => null, 'note' => null]);
        Report::query()->where('target_type', 'user')->where('target_id', $user->getKey())->update(['snapshot' => null, 'target_label' => null]);
        Report::query()->where('decided_by', $user->getKey())->update(['decided_by' => null]);
    }

    private function throttle(User $user): void
    {
        $max = (int) config('reports.limit_per_day', 20);

        if ($max > 0 && Report::query()->where('reporter_id', $user->getKey())->where('created_at', '>=', now()->subDay())->count() >= $max) {
            throw ReportException::tooMany();
        }
    }

    /** With the option on: enough different people reporting one target hides it at once, until an admin decides. */
    private function autoHide(ReportTarget $target, Model $model, string $type, int $id): void
    {
        $after = (string) config('reports.auto_hide_after', 'off');

        if ($after === 'off' || ! ctype_digit($after) || ! $target instanceof HidesContent) {
            return;
        }

        DB::transaction(function () use ($target, $model, $type, $id, $after): void {
            $open = Report::query()->where('target_type', $type)->where('target_id', $id)->where('status', Report::OPEN);

            if ((clone $open)->lockForUpdate()->whereNotNull('content_hidden_at')->exists() || (clone $open)->distinct()->count('reporter_id') < (int) $after) {
                return;
            }

            $target->hide($model, null, null);

            $open->update(['content_hidden_at' => now(), 'auto_hidden' => true, 'updated_at' => now()]);
        });
    }
}
