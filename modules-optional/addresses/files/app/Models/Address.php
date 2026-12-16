<?php

namespace App\Models;

use App\Support\Modules\ModelRelations;
use App\Traits\SearchAndFilterAbilities;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Address extends Model
{
    use SearchAndFilterAbilities;

    protected $guarded = [];

    public array $searchableFields = [
        'user_id',
        'name',
        'phone_code',
        'phone',
        'address',
        'street_name',
        'building_number',
        'lat',
        'lng',
        'is_default',
        'created_at',
        'updated_at',
    ];

    public function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active'  => 'boolean',
        ];
    }

    # ## Scopes ###
    public function scopeDefault($query): void
    {
        $query->where('is_default', true);
    }

    public function scopeActive($query): void
    {
        $query->where('is_active', true);
    }

    public function scopeForUser($query, int $user_id): void
    {
        $query->where('user_id', $user_id);
    }

    # ## Relations ###
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    # country, region, city and district relations (and their <level>_id columns) are added by the geo modules.

    /**
     * The geo levels installed in this project, parents first. Used to eager-load and to validate addresses.
     *
     * @return array<int, string>
     */
    public static function geoRelations(): array
    {
        return array_values(array_filter(['country', 'region', 'city', 'district'], fn (string $r): bool => ModelRelations::has(self::class, $r)));
    }
}
