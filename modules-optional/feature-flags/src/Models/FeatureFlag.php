<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Feature flag model for managing server-side feature toggles.
 *
 * @package Modules\FeatureFlags\Models
 *
 * @property int $id
 * @property string $key
 * @property bool $is_enabled
 * @property array|null $targeting_rules
 * @property string|null $description
 */
class FeatureFlag extends Model
{
    protected $fillable = [
        'key',
        'is_enabled',
        'targeting_rules',
        'description',
    ];

    protected $casts = [
        'is_enabled'      => 'boolean',
        'targeting_rules' => 'array',
    ];
}
