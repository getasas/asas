<?php

declare(strict_types=1);

namespace Modules\GeoDistrict\Models;

use App\Core\Traits\HidesTranslationsRelation;
use App\Traits\SearchAndFilterAbilities;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\GeoCity\Models\City;

/**
 * A district of a city: Al Olaya (Riyadh), Al Hamra (Jeddah).
 */
class District extends Model
{
    use HidesTranslationsRelation, SearchAndFilterAbilities, Translatable;

    protected $guarded = [];

    public array $translatedAttributes = ['name', 'slug'];

    public array $searchableFields = ['name', 'slug', 'city_id', 'is_active'];

    protected function casts(): array
    {
        return [
            'lat'       => 'float',
            'lng'       => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive($query): void
    {
        $query->where('is_active', true);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }
}
