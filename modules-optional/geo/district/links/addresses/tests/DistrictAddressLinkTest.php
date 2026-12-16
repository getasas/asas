<?php

declare(strict_types=1);

namespace Modules\GeoDistrict\Tests;

use App\Models\Address;
use App\Support\Modules\ModelRelations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\GeoDistrict\Models\District;
use Tests\TestCase;

/**
 * Present only when geo-district and addresses are both installed.
 */
final class DistrictAddressLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_addresses_get_a_district(): void
    {
        $this->assertTrue(Schema::hasColumn('addresses', 'district_id'));
        $this->assertTrue(ModelRelations::has(Address::class, 'district'));
        $this->assertInstanceOf(District::class, (new Address)->district()->getRelated());
        $this->assertContains('district', Address::geoRelations());
    }
}
