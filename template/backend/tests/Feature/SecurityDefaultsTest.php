<?php

namespace Tests\Feature;

use Tests\TestCase;

class SecurityDefaultsTest extends TestCase
{
    private const URL = '/api/v1/client/auth/login';

    public function test_api_responses_carry_security_headers_errors_included(): void
    {
        foreach ([$this->getJson('/api/v1/health'), $this->getJson('/api/v1/nothing-here')] as $response) {
            $response->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Referrer-Policy', 'no-referrer')
                ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
                ->assertHeaderMissing('Strict-Transport-Security');
        }
    }

    public function test_hsts_is_sent_only_over_https_when_configured(): void
    {
        config(['security.headers.hsts_max_age' => 3600]);

        $this->getJson('/api/v1/health')->assertHeaderMissing('Strict-Transport-Security');
        $this->getJson('https://localhost/api/v1/health')->assertHeader('Strict-Transport-Security', 'max-age=3600');
    }

    public function test_a_body_that_is_too_large_is_refused_in_the_envelope(): void
    {
        config(['security.limits.max_body_kb' => 1]);

        $this->postJson(self::URL, ['login' => str_repeat('a', 2000)])
            ->assertStatus(413)
            ->assertJsonPath('status', 'fail')
            ->assertJsonPath('message', 'The request is larger than 1 KB.')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_depth_list_length_and_value_count_are_limited(): void
    {
        config(['security.limits.max_depth' => 3, 'security.limits.max_items' => 5, 'security.limits.max_fields' => 8]);

        $this->postJson(self::URL, ['a' => ['b' => ['c' => ['d' => 1]]]])
            ->assertStatus(422)->assertJsonPath('message', 'The request is nested deeper than 3 levels.');

        $this->postJson(self::URL, ['ids' => range(1, 6)])
            ->assertStatus(422)->assertJsonPath('message', 'The request has a list with more than 5 items.');

        $this->postJson(self::URL, ['a' => range(1, 5), 'b' => range(1, 5)])
            ->assertStatus(422)->assertJsonPath('message', 'The request has more than 8 values.');

        $this->getJson('/api/v1/health?'.http_build_query(['ids' => range(1, 6)]))->assertStatus(422);
    }
}
