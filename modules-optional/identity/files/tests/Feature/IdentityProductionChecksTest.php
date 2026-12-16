<?php

namespace Tests\Feature;

use App\Support\ProductionChecks;
use Tests\TestCase;

class IdentityProductionChecksTest extends TestCase
{
    private function safeSettings(): void
    {
        config([
            'app.env'                         => 'production',
            'app.debug'                       => false,
            'app.name'                        => 'acme',
            'app.key'                         => 'base64:'.base64_encode(str_repeat('k', 32)),
            'jwt.secret'                      => str_repeat('s', 40),
            'sms.driver'                      => 'acme',
            'sms.drivers'                     => ['acme' => ['class' => 'AcmeDriver']],
            'mail.default'                    => 'smtp',
            'verification.fixed_code'         => null,
            'payments.driver'                 => 'moyasar',
            'payments.drivers.moyasar.tested' => true,
        ]);
    }

    public function test_safe_settings_pass(): void
    {
        $this->safeSettings();

        $this->assertSame([], ProductionChecks::problems());
    }

    public function test_a_short_jwt_secret_is_named(): void
    {
        $this->safeSettings();
        config(['jwt.secret' => 'short']);

        $problems = ProductionChecks::problems();

        $this->assertCount(1, $problems);
        $this->assertStringContainsString('JWT_SECRET', $problems[0]);
    }

    public function test_the_log_sms_driver_is_named(): void
    {
        $this->safeSettings();
        config(['sms.driver' => 'log']);

        $problems = ProductionChecks::problems();

        $this->assertCount(1, $problems);
        $this->assertStringContainsString('SMS_DRIVER', $problems[0]);
    }

    public function test_an_unknown_sign_in_or_registration_value_is_named(): void
    {
        $this->safeSettings();
        config(['identity.login_field' => 'sms', 'identity.registration' => 'maybe']);

        $problems = implode(' ', ProductionChecks::problems());

        $this->assertStringContainsString('IDENTITY_LOGIN_FIELD', $problems);
        $this->assertStringContainsString('IDENTITY_REGISTRATION', $problems);
    }

    public function test_a_listed_phone_country_with_no_number_rule_is_named(): void
    {
        $this->safeSettings();
        config(['verification.phone.countries' => ['966', '44']]);

        $problems = ProductionChecks::problems();

        $this->assertCount(1, $problems);
        $this->assertStringContainsString('VERIFICATION_PHONE_COUNTRIES', $problems[0]);
        $this->assertStringContainsString('44', $problems[0]);
    }

    public function test_other_countries_with_the_taqnyat_driver_get_a_warning_and_saudi_only_does_not(): void
    {
        $this->safeSettings();
        config(['sms.driver' => 'taqnyat', 'sms.drivers' => ['taqnyat' => ['class' => 'TaqnyatDriver']]]);

        config(['verification.phone.countries' => ['966']]);
        $this->assertStringNotContainsString('VERIFICATION_PHONE_COUNTRIES', implode(' ', ProductionChecks::warnings()));

        config(['verification.phone.countries' => ['966', '971']]);
        $this->assertStringContainsString('VERIFICATION_PHONE_COUNTRIES', implode(' ', ProductionChecks::warnings()));
    }
}
