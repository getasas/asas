<?php

declare(strict_types=1);

namespace Modules\GeoRegion\Tests;

use App\Models\Address;
use App\Support\Modules\ModelRelations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\GeoRegion\Models\Region;
use Tests\TestCase;

/**
 * Present only when geo-region and addresses are both installed.
 */
final class RegionAddressLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_addresses_get_a_region(): void
    {
        $this->assertTrue(Schema::hasColumn('addresses', 'region_id'));
        $this->assertTrue(ModelRelations::has(Address::class, 'region'));
        $this->assertInstanceOf(Region::class, (new Address)->region()->getRelated());
        $this->assertContains('region', Address::geoRelations());
    }
}
