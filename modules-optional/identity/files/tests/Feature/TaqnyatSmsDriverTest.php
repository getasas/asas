<?php

namespace Tests\Feature;

use App\Infrastructure\Sms\Drivers\TaqnyatSmsDriver;
use App\Infrastructure\Sms\SmsDriverUnavailable;
use App\Infrastructure\Sms\SmsManager;
use App\Infrastructure\Sms\SmsSender;
use App\Infrastructure\Sms\SmsTemporaryFailure;
use App\Models\SmsDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Verification\Notifications\SendPhoneVerification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The Taqnyat driver, verified with Http::fake only (no live call, no key). */
class TaqnyatSmsDriverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sms.driver'                  => 'taqnyat',
            'sms.drivers.taqnyat.api_key' => 'test-key',
            'sms.drivers.taqnyat.sender'  => 'Sender',
        ]);
    }

    public function test_numbers_become_international_digits(): void
    {
        $this->assertSame('966512345678', TaqnyatSmsDriver::normalize('0512345678'));
        $this->assertSame('966512345678', TaqnyatSmsDriver::normalize('+966 51 234 5678'));
        $this->assertSame('966512345678', TaqnyatSmsDriver::normalize('00966512345678'));
        $this->assertSame('966512345678', TaqnyatSmsDriver::normalize('512345678'));
        $this->assertSame('966512345678', TaqnyatSmsDriver::normalize('+966512345678'));
        $this->assertSame('971501234567', TaqnyatSmsDriver::normalize('+971501234567'));
        $this->assertSame('971501234567', TaqnyatSmsDriver::normalize('00971501234567'));
        $this->assertSame('971501234567', TaqnyatSmsDriver::normalize('+971 50 123 4567'));
        $this->assertSame('201012345678', TaqnyatSmsDriver::normalize('01012345678', '20'));
    }

    public function test_the_driver_never_adds_the_default_code_twice(): void
    {
        $this->assertSame('966512345678', TaqnyatSmsDriver::normalize('966512345678'));
        $this->assertSame('201012345678', TaqnyatSmsDriver::normalize('201012345678', '20'));
        $this->assertSame('966966512345', TaqnyatSmsDriver::normalize('966512345')); // too short to carry the code: national
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function registrations(): array
    {
        return [
            'written with +966'            => ['+966512345678', '966', '966512345678'],
            'local 05 with phone_code 966' => ['0512345678', '966', '966512345678'],
            'written with 00966'           => ['00966512345678', '966', '966512345678'],
            'national without the zero'    => ['512345678', '966', '966512345678'],
        ];
    }

    #[DataProvider('registrations')]
    public function test_a_registration_code_goes_to_the_full_international_number(string $phone, string $phoneCode, string $expected): void
    {
        config(['identity.login_field' => 'phone']);
        Http::fake(['api.taqnyat.sa/*' => Http::response(['messageId' => 1], 201)]);

        $this->postJson('/api/v1/client/auth/register', [
            'full_name' => 'New Person', 'password' => 'a-good-pass', 'password_confirmation' => 'a-good-pass',
            'phone'     => $phone, 'phone_code' => $phoneCode,
        ])->assertStatus(201);

        Http::assertSent(fn (Request $r): bool => $r['recipients'] === [$expected]);
        Http::assertSentCount(1);
    }

    public function test_the_sender_builds_the_number_from_the_phone_code_and_sms_test_takes_it(): void
    {
        Http::fake(['api.taqnyat.sa/*' => Http::response(['messageId' => 1], 201)]);

        app(SmsSender::class)->send('01012345678', 'x', '20');
        $this->artisan('sms:test', ['phone' => '01012345678', '--phone-code' => '20'])->assertSuccessful();

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r): bool => $r['recipients'] === ['201012345678']);
    }

    public function test_manager_resolves_the_driver_and_the_message_goes_to_the_provider(): void
    {
        Http::fake(['api.taqnyat.sa/*' => Http::response(['messageId' => 77], 201)]);

        $result = app(SmsSender::class)->send('0512345678', 'code 1111');

        $this->assertTrue($result->ok);
        $this->assertSame('77', $result->messageId);
        Http::assertSent(fn (Request $r): bool => $r->url() === 'https://api.taqnyat.sa/v1/messages'
            && $r->hasHeader('Authorization', 'Bearer test-key')
            && $r['recipients'] === ['966512345678']
            && $r['sender']     === 'Sender'
            && $r['body']       === 'code 1111');

        $row = SmsDelivery::firstOrFail();
        $this->assertSame('taqnyat', $row->driver);
        $this->assertSame('sent', $row->status);
    }

    public function test_a_refusal_is_a_failed_result_without_the_provider_body(): void
    {
        Http::fake(['api.taqnyat.sa/*' => Http::response(['message' => 'Invalid recipient 966512345678', 'statusCode' => 400], 400)]);

        $result = app(SmsSender::class)->send('0512345678', 'x');

        $this->assertFalse($result->ok);
        $this->assertStringContainsString('400', $result->error);
        $this->assertStringNotContainsString('966512345678', $result->error);
        $this->assertSame('failed', SmsDelivery::firstOrFail()->status);
    }

    public function test_a_network_error_throws_and_is_recorded(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        try {
            app(SmsSender::class)->send('0512345678', 'x');
            $this->fail('A transport error must throw so a queued job can retry.');
        } catch (ConnectionException) {
            $this->assertSame('failed', SmsDelivery::firstOrFail()->status);
        }
    }

    public function test_throttling_and_outages_throw_so_a_job_can_retry_but_a_refusal_does_not(): void
    {
        foreach ([429, 500, 503] as $status) {
            Http::swap(new HttpFactory);
            Http::fake(['api.taqnyat.sa/*' => Http::response(['message' => 'busy 966512345678'], $status)]);

            try {
                app(SmsSender::class)->send('0512345678', 'x');
                $this->fail("HTTP $status must throw.");
            } catch (SmsTemporaryFailure $e) {
                $this->assertStringContainsString((string) $status, $e->getMessage());
                $this->assertStringNotContainsString('966512345678', $e->getMessage());
            }
        }

        $this->assertSame(3, SmsDelivery::where('status', 'failed')->count());

        Http::swap(new HttpFactory);
        Http::fake(['api.taqnyat.sa/*' => Http::response([], 422)]);
        $this->assertFalse(app(SmsSender::class)->send('0512345678', 'x')->ok);
    }

    public function test_the_code_request_answers_cleanly_when_the_provider_is_down(): void
    {
        $this->seed();
        config(['verification.fixed_code' => null]);
        Http::fake(['api.taqnyat.sa/*' => Http::response(['message' => 'busy 966500000003'], 503)]);

        // Queued (the real setup): the request is answered and the job is left to retry.
        Queue::fake();
        $this->postJson('/api/v1/client/auth/forgot-password', ['login' => '0500000003'])->assertOk();
        Queue::assertPushed(SendQueuedNotifications::class, fn ($job) => $job->notification instanceof SendPhoneVerification);
    }

    public function test_the_code_request_does_not_leak_provider_text_even_when_run_inline(): void
    {
        $this->seed();
        config(['verification.fixed_code' => null, 'app.debug' => false]);
        Http::fake(['api.taqnyat.sa/*' => Http::response(['message' => 'busy 966500000003'], 503)]);

        $response = $this->postJson('/api/v1/client/auth/forgot-password', ['login' => '0500000003']);

        $response->assertStatus(422); // the verification layer's own generic answer, not a raw 500
        $this->assertStringNotContainsString('Taqnyat', $response->getContent());
        $this->assertStringNotContainsString('busy', $response->getContent());
        $this->assertSame('failed', SmsDelivery::firstOrFail()->status);
    }

    public function test_missing_credentials_throw_and_nothing_is_sent(): void
    {
        config(['sms.drivers.taqnyat.api_key' => null]);
        Http::fake();

        $this->expectException(SmsDriverUnavailable::class);

        try {
            (new SmsManager)->driver()->send('0512345678', 'x');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_sms_test_command_reports_success_and_failure(): void
    {
        Http::fake(['api.taqnyat.sa/*' => Http::response(['messageId' => 5], 201)]);
        $this->artisan('sms:test', ['phone' => '0512345678'])->expectsOutputToContain('Sent to')->assertSuccessful();

        Http::swap(new HttpFactory);
        Http::fake(['api.taqnyat.sa/*' => Http::response([], 401)]);
        $this->artisan('sms:test', ['phone' => '0512345678'])->expectsOutputToContain('Refused')->assertFailed();
    }
}
