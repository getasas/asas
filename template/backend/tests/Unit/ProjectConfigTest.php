<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ProjectCurrency;
use RuntimeException;
use Tests\TestCase;

final class ProjectConfigTest extends TestCase
{
    public function test_country_defaults_to_sa_and_its_data_is_loaded(): void
    {
        $this->assertSame('sa', config('project.country'));
        $this->assertSame('SAR', config('countries.sa.currency'));
        $this->assertSame('SAR', ProjectCurrency::code());
        $this->assertSame('15', config('project.vat_rate'));
    }

    public function test_geo_defaults_follow_the_project_country_and_currency(): void
    {
        $this->assertSame('SA', config('geo.default_country'));
        $this->assertSame('SAR', config('geo.default_currency'));
    }

    public function test_one_currency_key_or_equal_keys_pass(): void
    {
        config(['project.currency_keys' => ['WALLET_CURRENCY' => 'SAR', 'PAYMENTS_CURRENCY' => 'SAR']]);

        ProjectCurrency::assertConsistent();

        $this->addToAssertionCount(1);
    }

    public function test_disagreeing_currency_keys_are_refused(): void
    {
        config(['project.currency_keys' => ['WALLET_CURRENCY' => 'SAR', 'PAYMENTS_CURRENCY' => 'USD']]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('WALLET_CURRENCY=SAR, PAYMENTS_CURRENCY=USD');

        ProjectCurrency::assertConsistent();
    }
}
