<?php

declare(strict_types=1);

namespace Modules\GeoRegion\Models;

use App\Core\Traits\HidesTranslationsRelation;
use App\Traits\SearchAndFilterAbilities;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Geo\Models\Country;

/**
 * A region of a country: Riyadh Region, Makkah Region (Saudi Arabia).
 * cities is added by the geo-city module when both are installed (its link to this module).
 */
class Region extends Model
{
    use HidesTranslationsRelation, SearchAndFilterAbilities, Translatable;

    protected $guarded = [];

    public array $translatedAttributes = ['name', 'slug'];

    public array $searchableFields = ['name', 'slug', 'country_id', 'is_active'];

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

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
