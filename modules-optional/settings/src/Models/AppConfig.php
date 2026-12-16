<?php

declare(strict_types=1);

namespace Modules\Settings\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Dynamic application configuration stored in database.
 *
 * Admin-editable key-value pairs delivered via the bootstrap endpoint.
 * Supports typed values (string, int, bool, json) and grouping for
 * organized admin panel display.
 *
 * @package Modules\Settings\Models
 *
 * @property int $id
 * @property string $key
 * @property string $type
 * @property string|null $value
 * @property string $group
 * @property array|null $metadata
 */
class AppConfig extends Model
{
    protected $fillable = [
        'key',
        'type',
        'value',
        'group',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    # ── Accessors ─────────────────────────────────────────────────────────────

    /**
     * Get the typed value based on the 'type' column.
     */
    public function getTypedValueAttribute(): mixed
    {
        return match ($this->type) {
            'int'   => (int) $this->value,
            'bool'  => filter_var($this->value, FILTER_VALIDATE_BOOLEAN),
            'json'  => json_decode($this->value, true),
            'float' => (float) $this->value,
            default => $this->value,
        };
    }
}
