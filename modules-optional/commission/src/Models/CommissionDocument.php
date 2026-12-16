<?php

declare(strict_types=1);

namespace Modules\Commission\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommissionDocument extends Model
{
    use Immutable;

    public const INVOICE = 'invoice';

    public const CREDIT_NOTE = 'credit_note';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'issued_at'              => 'datetime',
            'seller'                 => 'array',
            'buyer'                  => 'array',
            'references'             => 'array',
            'authority'              => 'array',
            'authority_submitted_at' => 'datetime',
        ];
    }

    /** Only what the ZATCA seam returns may be written after issue. */
    protected function mutableColumns(): array
    {
        return ['authority', 'authority_submitted_at'];
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(CommissionStatement::class, 'statement_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CommissionLine::class, 'document_id')->orderBy('id');
    }
}
