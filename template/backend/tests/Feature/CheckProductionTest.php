<?php

namespace Tests\Feature;

use App\Support\ProductionChecks;
use Tests\TestCase;

class CheckProductionTest extends TestCase
{
    private function safeSettings(): void
    {
        config([
            'app.env'                         => 'production',
            'app.debug'                       => false,
            'app.name'                        => 'acme',
            'app.key'                         => 'base64:'.base64_encode(str_repeat('k', 32)),
            'mail.default'                    => 'smtp',
            'verification.fixed_code'         => null,
            'payments.driver'                 => 'moyasar',
            'payments.drivers.moyasar.tested' => true,
        ]);
    }

    public function test_safe_settings_pass(): void
    {
        $this->safeSettings();

        $this->assertSame([], ProductionChecks::core());
    }

    public function test_each_unsafe_setting_is_named(): void
    {
        $unsafe = [
            'APP_ENV'                 => ['app.env' => 'local'],
            'APP_DEBUG'               => ['app.debug' => true],
            'APP_NAME'                => ['app.name' => 'Laravel'],
            'APP_KEY'                 => ['app.key' => ''],
            'MAIL_MAILER'             => ['mail.default' => 'log'],
            'VERIFICATION_FIXED_CODE' => ['verification.fixed_code' => '1111'],
        ];

        foreach ($unsafe as $key => $setting) {
            $this->safeSettings();
            config($setting);

            $problems = ProductionChecks::core();

            $this->assertCount(1, $problems, $key);
            $this->assertStringContainsString($key, $problems[0]);
        }

        $this->artisan('check:production')->assertFailed();
    }

    public function test_a_module_can_add_its_own_check(): void
    {
        $this->safeSettings();
        ProductionChecks::add('example', fn (): array => config('example.broken') ? ['EXAMPLE is broken.'] : []);

        $this->assertNotContains('EXAMPLE is broken.', ProductionChecks::problems());

        config(['example.broken' => true]);
        $this->assertContains('EXAMPLE is broken.', ProductionChecks::problems());
    }
}
