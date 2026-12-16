<?php

declare(strict_types=1);

namespace Modules\Settings\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Settings\Models\AppConfig;

class AppConfigSeeder extends Seeder
{
    public function run(): void
    {
        # A project fills the empty values in the admin. No made-up phone, address or link: they would look real.
        $settings = [
            # App group
            ['group' => 'app', 'key' => 'app_name', 'value' => (string) config('app.name'), 'type' => 'string'],
            ['group' => 'app', 'key' => 'app_description', 'value' => '', 'type' => 'string'],
            ['group' => 'app', 'key' => 'default_locale', 'value' => 'ar', 'type' => 'string'],
            ['group' => 'app', 'key' => 'default_currency', 'value' => (string) config('project.currency', 'SAR'), 'type' => 'string'],

            # Contact group
            ['group' => 'contact', 'key' => 'support_email', 'value' => '', 'type' => 'string'],
            ['group' => 'contact', 'key' => 'support_phone', 'value' => '', 'type' => 'string'],
            ['group' => 'contact', 'key' => 'whatsapp', 'value' => '', 'type' => 'string'],

            # Social group
            ['group' => 'social', 'key' => 'facebook', 'value' => '', 'type' => 'string'],
            ['group' => 'social', 'key' => 'instagram', 'value' => '', 'type' => 'string'],
            ['group' => 'social', 'key' => 'twitter', 'value' => '', 'type' => 'string'],
            ['group' => 'social', 'key' => 'tiktok', 'value' => '', 'type' => 'string'],

            # UI group
            ['group' => 'ui', 'key' => 'primary_color', 'value' => '#1d4ed8', 'type' => 'string'],
        ];

        # Only missing keys are added: a value an admin changed survives every db:seed.
        foreach ($settings as $setting) {
            AppConfig::firstOrCreate(['key' => $setting['key']], $setting);
        }
    }
}
