<?php

declare(strict_types=1);

namespace Modules\Reviews\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Reviews\Testing\ReviewsHelpers;
use Tests\TestCase;

/** Reviews answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class ReviewsArabicTest extends TestCase
{
    use RefreshDatabase, ReviewsHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootReviews();
    }

    protected function tearDown(): void
    {
        $this->tearDownReviews();
        parent::tearDown();
    }

    public function test_saving_and_refusing_a_review_answer_in_arabic(): void
    {
        $customer = $this->client();
        $source   = $this->finished($customer);

        $this->withHeader('Accept-Language', 'ar');

        $this->review($customer, $source)->assertCreated()->assertJsonPath('message', 'تم حفظ التقييم بنجاح.');
        $this->review($customer, $source)->assertStatus(409)->assertJsonPath('message', 'سبق أن قمت بتقييم هذا.');
    }

    public function test_field_names_in_validation_errors_are_arabic(): void
    {
        $customer = $this->client();

        $this->withHeader('Accept-Language', 'ar');

        $this->review($customer, $this->finished($customer), ['stars' => 'five'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'يجب أن يكون حقل عدد النجوم عددًا صحيحًا.');
    }
}
