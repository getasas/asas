<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\FeatureFlags\Models\FeatureFlag;

class FeatureFlagSeeder extends Seeder
{
    public function run(): void
    {
        $flags = [
            ['key' => 'enable_notifications', 'is_enabled' => true, 'description' => 'Enable push notifications system-wide'],
            ['key' => 'enable_wallet', 'is_enabled' => true, 'description' => 'Enable wallet and points system'],
            ['key' => 'enable_cod', 'is_enabled' => true, 'description' => 'Enable cash on delivery payment method'],
            ['key' => 'enable_reviews', 'is_enabled' => false, 'description' => 'Enable product reviews feature'],
            ['key' => 'maintenance_mode', 'is_enabled' => false, 'description' => 'Put the app in maintenance mode for clients'],
        ];

        foreach ($flags as $flag) {
            // A flag already there keeps the value an admin set, so the seeder can run again.
            FeatureFlag::firstOrCreate(['key' => $flag['key']], $flag);
        }
    }
}
