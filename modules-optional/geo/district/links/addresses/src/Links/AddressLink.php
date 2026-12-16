<?php

declare(strict_types=1);

namespace Modules\GeoDistrict\Links;

use App\Models\Address;
use App\Support\Modules\ModelRelations;
use Modules\GeoDistrict\Models\District;

/**
 * geo-district + addresses link: addresses.district_id and the relation. Copied in only when both modules are
 * installed (at install or later, whichever comes second); the module provider calls register() when this class exists.
 */
final class AddressLink
{
    public static function register(): void
    {
        ModelRelations::add(Address::class, 'district', fn (Address $address) => $address->belongsTo(District::class, 'district_id'));
    }
}
