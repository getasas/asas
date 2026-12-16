<?php

declare(strict_types=1);

namespace Modules\Consent\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Evidence that a user accepted a version. Written once: it is never edited or deleted through the model.
 * Only ConsentService writes past that: the IP and user agent of a deleted account, account_closed_at, and
 * the removal of a deleted account's records after retention-years.
 */
class ConsentAcceptance extends Model
{
    public $timestamps = false;

    protected $table = 'consent_acceptances';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A consent record is never edited.'));
        static::deleting(fn () => throw new LogicException('A consent record is never deleted.'));
    }

    protected function casts(): array
    {
        return ['number' => 'integer', 'accepted_at' => 'datetime', 'account_closed_at' => 'datetime'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(ConsentDocument::class, 'document_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
