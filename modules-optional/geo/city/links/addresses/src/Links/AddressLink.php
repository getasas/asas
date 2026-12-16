<?php

declare(strict_types=1);

namespace Modules\GeoCity\Links;

use App\Models\Address;
use App\Support\Modules\ModelRelations;
use Modules\GeoCity\Models\City;

/**
 * geo-city + addresses link: addresses.city_id and the relation. Copied in only when both modules are
 * installed (at install or later, whichever comes second); the module provider calls register() when this class exists.
 */
final class AddressLink
{
    public static function register(): void
    {
        ModelRelations::add(Address::class, 'city', fn (Address $address) => $address->belongsTo(City::class, 'city_id'));
    }
}
