<?php

declare(strict_types=1);

namespace Modules\Sliders\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sliders answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class SlidersArabicTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_listing_answers_by_the_header(): void
    {
        $this->getJson('/api/v1/client/sliders', ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('message', 'تم جلب البنرات بنجاح');

        $this->getJson('/api/v1/client/sliders', ['Accept-Language' => 'en-US'])
            ->assertOk()
            ->assertJsonPath('message', 'Sliders retrieved successfully');

        $this->getJson('/api/v1/client/sliders?provider_id=x', ['Accept-Language' => 'ar'])
            ->assertStatus(422);
    }
}
