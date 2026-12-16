<?php

declare(strict_types=1);

namespace Modules\Shipping\Models;

use App\Core\Traits\HidesTranslationsRelation;
use App\Traits\SearchAndFilterAbilities;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Geo\Models\Country;
use Modules\GeoCity\Models\City;

/**
 * Shipping Zone — groups regions into delivery pricing tiers.
 *
 * Decouples logistics pricing from geographic boundaries.
 * A zone belongs to a country and delivers to a set of its cities.
 */
class ShippingZone extends Model
{
    use HidesTranslationsRelation, SearchAndFilterAbilities, Translatable;

    protected $guarded = [];

    public array $translatedAttributes = ['name', 'slug'];

    public array $searchableFields = ['name', 'country_id', 'is_active'];

    protected function casts(): array
    {
        return [
            'shipping_cost'         => 'decimal:2',
            'delivery_eta_min_days' => 'integer',
            'delivery_eta_max_days' => 'integer',
            'is_active'             => 'boolean',
        ];
    }

    # ── Scopes ────────────────────────────────────────────────────────────────

    public function scopeActive($query): void
    {
        $query->where('is_active', true);
    }

    public function scopeCountry($query, int $countryId): void
    {
        $query->where('country_id', $countryId);
    }

    # ── Relations (the module depends on geo) ─────────────────────────────────

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_id');
    }

    public function cities(): HasMany
    {
        return $this->hasMany(City::class, 'shipping_zone_id');
    }
}
