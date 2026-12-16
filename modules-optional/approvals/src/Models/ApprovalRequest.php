<?php

declare(strict_types=1);

namespace Modules\Approvals\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A proposed change. Written only by the Approvals service. */
class ApprovalRequest extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'proposed'        => 'array',
            'original'        => 'array',
            'rejected_fields' => 'array',
            'decided_at'      => 'datetime',
        ];
    }

    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function submittedBy(): MorphTo
    {
        return $this->morphTo('submitted_by');
    }

    public function decidedBy(): MorphTo
    {
        return $this->morphTo('decided_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }
}
