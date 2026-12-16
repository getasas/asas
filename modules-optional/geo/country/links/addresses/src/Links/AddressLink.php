<?php

declare(strict_types=1);

namespace Modules\Geo\Links;

use App\Models\Address;
use App\Support\Modules\ModelRelations;
use Modules\Geo\Models\Country;

/**
 * geo + addresses link: addresses.country_id and the relation. Copied in only when both modules are
 * installed (at install or later, whichever comes second); the module provider calls register() when this class exists.
 */
final class AddressLink
{
    public static function register(): void
    {
        ModelRelations::add(Address::class, 'country', fn (Address $address) => $address->belongsTo(Country::class, 'country_id'));
        ModelRelations::add(Country::class, 'addresses', fn (Country $country) => $country->hasMany(Address::class, 'country_id'));
    }
}
