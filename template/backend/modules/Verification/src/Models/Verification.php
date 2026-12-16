<?php

namespace Modules\Verification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

class Verification extends Model
{
    protected $fillable = [
        'token',
        'type',
        'phone_code',
        'purpose',
        'target',
        'code',
        'expires_at',
        'verified_at',
        'attempts',
    ];

    protected array $dates = [
        'expires_at',
        'verified_at',
    ];

    # ## Scopes ###
    public function scopeOfType($query, string $type): void
    {
        $query->where('type', $type);
    }

    public function scopeOfTarget($query, string $target): void
    {
        $query->where('target', $target);
    }

    public function scopeOfVerifiable($query, Model $verifiable): void
    {
        $query->where('verifiable_type', $verifiable->getMorphClass())
            ->where('verifiable_id', $verifiable->getKey());
    }

    public function scopeExpired($query): void
    {
        $query->where('expires_at', '<', now());
    }

    # ## Relations ###
    public function verifiable(): Relation
    {
        return $this->morphTo();
    }
}
