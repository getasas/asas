<?php

namespace App\Models;

use App\Core\Traits\HidesTranslationsRelation;
use App\Traits\SearchAndFilterAbilities;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model implements TranslatableContract
{
    use HidesTranslationsRelation, SearchAndFilterAbilities, Translatable;

    protected $guarded = [];

    public array $translatedAttributes = ['name'];

    public array $searchableFields = [
        'is_active',
        'name',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    # ## Accessors ###
    public function getIsInactiveRoleAttribute(): bool
    {
        return $this->is_active == 0;
    }

    # ## Scopes ###
    public function scopeActive($query): void
    {
        $query->where('is_active', 1);
    }

    # ## Relations ###
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_role');
    }
}
