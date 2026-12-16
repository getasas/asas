<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Support\Modules\Seeders;
use Illuminate\Database\Seeder;
use Modules\FeatureFlags\Database\Seeders\FeatureFlagSeeder;
use Modules\Geo\Database\Seeders\GeoSeeder;
use Modules\Settings\Database\Seeders\AppConfigSeeder;
use Modules\Shipping\Database\Seeders\ShippingZoneSeeder;

/**
 * Main database seeder — seeds all entities in dependency order.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        # Places first (GeoSeeder seeds every installed geo level), then shipping zones, which point at cities.
        $this->call(array_merge(
            array_values(array_filter([GeoSeeder::class, ShippingZoneSeeder::class], 'class_exists')),
            # Seeders of the installed layers (permissions, roles, users, content), in their registered order.
            Seeders::ordered(),
            $this->moduleSeeders(),
        ));
    }

    /**
     * Seeders of optional modules, run only when the module is installed.
     *
     * @return array<int, class-string>
     */
    private function moduleSeeders(): array
    {
        return array_values(array_filter([
            AppConfigSeeder::class,
            FeatureFlagSeeder::class,
        ], 'class_exists'));
    }
}
