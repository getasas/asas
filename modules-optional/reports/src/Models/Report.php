<?php

declare(strict_types=1);

namespace Modules\Reports\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One report of one target by one user. Written only by ReportService (fully guarded). The target is a stored alias and id, not a relation. */
class Report extends Model
{
    public const OPEN = 'open';

    public const DISMISSED = 'dismissed';

    public const ACTIONED = 'actioned';

    protected $table = 'content_reports';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'snapshot'          => 'array',
            'decided_at'        => 'datetime',
            'content_hidden_at' => 'datetime',
            'auto_hidden'       => 'boolean',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id')->withTrashed();
    }

    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    public static function openKey(int $reporterId, string $type, int $id): string
    {
        return "{$reporterId}:{$type}:{$id}";
    }
}
