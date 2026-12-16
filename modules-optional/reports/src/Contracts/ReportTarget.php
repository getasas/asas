<?php

declare(strict_types=1);

namespace Modules\Reports\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One kind of model that can be reported (a review, a chat message, a user, a project's own model). The five answers
 * of docs/MODULE-CONVENTIONS.md section 8. Register it with ReportTargets::register() in a provider's boot()
 * (a link in links/<owner>/ does it for another module's model).
 *
 * Needs beyond these five are optional interfaces the same class may also implement: HidesContent (hide it),
 * PresentsReportedContent (show it to the admin).
 */
interface ReportTarget
{
    /** The model's morph alias: lowercase letters, digits, _, up to 40. */
    public function alias(): string;

    /** The model with this id, whatever its state (hidden and soft-deleted included), or null. Admin screens and stored reports use it. */
    public function find(int $id): ?Model;

    /** What this user may see, so what they may report: no limit() or offset(); hidden, deleted and their own items are for the target to leave out or not. */
    public function visible(User $user): Builder;

    /** A short name for the admin screen, for example "Review #12". No secrets. */
    public function label(Model $model): string;

    /** The user answerable for the model (its author, the account), or null. Reporting your own content is refused with it. */
    public function ownerId(Model $model): ?int;
}
