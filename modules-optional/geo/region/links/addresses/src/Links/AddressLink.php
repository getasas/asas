<?php

declare(strict_types=1);

namespace Modules\GeoRegion\Links;

use App\Models\Address;
use App\Support\Modules\ModelRelations;
use Modules\GeoRegion\Models\Region;

/**
 * geo-region + addresses link: addresses.region_id and the relation. Copied in only when both modules are
 * installed (at install or later, whichever comes second); the module provider calls register() when this class exists.
 */
final class AddressLink
{
    public static function register(): void
    {
        ModelRelations::add(Address::class, 'region', fn (Address $address) => $address->belongsTo(Region::class, 'region_id'));
    }
}
