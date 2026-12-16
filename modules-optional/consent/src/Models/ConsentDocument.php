<?php

declare(strict_types=1);

namespace Modules\Consent\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One version of the privacy policy or of the terms. A draft can be edited; a published version never changes.
 */
class ConsentDocument extends Model
{
    public const KINDS = ['privacy', 'terms'];

    protected $table = 'consent_documents';

    protected $fillable = ['kind', 'requires_acceptance', 'title', 'content', 'created_by'];

    protected function casts(): array
    {
        return [
            'title'               => 'array',
            'content'             => 'array',
            'number'              => 'integer',
            'requires_acceptance' => 'boolean',
            'published_at'        => 'datetime',
        ];
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at');
    }

    /** The text in the request language, Arabic when that language has none. */
    public function text(string $field): string
    {
        $values = (array) $this->getAttribute($field);

        return (string) ($values[app()->getLocale()] ?? $values['ar'] ?? '');
    }

    public function hashText(): string
    {
        $text = ['title' => (array) $this->title, 'content' => (array) $this->content];
        ksort($text['title']);
        ksort($text['content']);

        return hash('sha256', (string) json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
