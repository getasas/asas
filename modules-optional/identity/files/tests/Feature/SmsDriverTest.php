<?php

namespace Tests\Feature;

use App\Contracts\Sms\SmsDriver;
use App\Infrastructure\Sms\LogSmsDriver;
use App\Infrastructure\Sms\PhoneMask;
use App\Infrastructure\Sms\SmsDriverUnavailable;
use App\Infrastructure\Sms\SmsManager;
use App\Infrastructure\Sms\SmsResult;
use App\Infrastructure\Sms\SmsSender;
use App\Models\SmsDelivery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Modules\Verification\Resolvers\NotificationResolver;
use Modules\Verification\Services\VerificationService;
use Tests\TestCase;

class SmsDriverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // These tests describe the log default; a project may select another driver in .env.
        config(['sms.driver' => 'log']);
    }

    public function test_default_driver_is_log_and_masks_the_phone_in_the_log(): void
    {
        Log::spy();

        $this->assertInstanceOf(LogSmsDriver::class, app(SmsDriver::class));

        app(SmsSender::class)->send('+966512345678', 'code 4321');

        Log::shouldHaveReceived('info')->withArgs(fn ($m) => str_contains($m, '+966*******78') && ! str_contains($m, '512345678'))->once();
    }

    public function test_delivery_is_recorded_masked_without_the_message(): void
    {
        app(SmsSender::class)->send('+966512345678', 'secret-code-9999');

        $row = SmsDelivery::firstOrFail();
        $this->assertSame('+966*******78', $row->phone);
        $this->assertSame('log', $row->driver);
        $this->assertSame('sent', $row->status);
        $this->assertStringNotContainsString('9999', json_encode($row->toArray()));
    }

    public function test_fake_driver_records_and_asserts(): void
    {
        $fake = app(SmsManager::class)->fake();

        app(SmsSender::class)->send('0551234567', 'hello');

        $fake->assertSentTo('+966551234567', 'hello'); // the sender hands drivers the international number
        $this->assertSame('fake', SmsDelivery::firstOrFail()->driver);
    }

    public function test_failed_result_is_recorded_as_failed_with_the_error(): void
    {
        $fake           = app(SmsManager::class)->fake();
        $fake->failWith = 'no credit';

        app(SmsSender::class)->send('0551234567', 'hello');

        $row = SmsDelivery::firstOrFail();
        $this->assertSame('failed', $row->status);
        $this->assertSame('no credit', $row->error);
    }

    public function test_production_refuses_log_and_fake_empty_and_unknown_drivers(): void
    {
        $this->app['env'] = 'production';

        foreach (['log', 'fake', '', 'nope'] as $name) {
            config(['sms.driver' => $name]);
            $this->expectedFailure(fn () => (new SmsManager)->driver(), $name);
        }
    }

    public function test_failure_in_production_is_recorded_and_rethrown(): void
    {
        $this->app['env'] = 'production';
        config(['sms.driver' => 'log']);

        $this->expectException(SmsDriverUnavailable::class);

        try {
            app(SmsSender::class)->send('0551234567', 'x');
        } finally {
            $this->assertSame('failed', SmsDelivery::firstOrFail()->status);
        }
    }

    public function test_configured_custom_driver_is_resolved(): void
    {
        config(['sms.driver' => 'acme', 'sms.drivers.acme' => ['class' => AcmeTestDriver::class, 'key' => 'k']]);

        $result = (new SmsManager)->driver()->send('0551234567', 'hi');

        $this->assertSame('acme_k', $result->messageId);
    }

    public function test_phone_mask_hides_the_middle(): void
    {
        $this->assertSame('+966*******78', PhoneMask::mask('+966512345678'));
        $this->assertSame('****', PhoneMask::mask('1234'));
    }

    public function test_otp_goes_through_the_sms_driver_end_to_end(): void
    {
        $this->seed();
        $fake = app(SmsManager::class)->fake();
        config(['verification.fixed_code' => null]);

        $token = $this->postJson('/api/v1/client/auth/forgot-password', ['login' => '0500000003'])
            ->assertOk()->json('data.verification_token');

        $sms = $fake->last();
        $this->assertSame('+966500000003', $sms['phone']); // local form typed, international form sent
        preg_match('/(\d{6})/', $sms['message'], $m);
        $this->assertNotEmpty($m, 'a random 6 digit code is in the message');
        $this->assertSame('sent', SmsDelivery::firstOrFail()->status);

        $this->postJson('/api/v1/client/auth/verify', ['login' => '0500000003', 'code' => $m[1], 'token' => $token])->assertOk();
        $this->assertNotNull(User::where('phone', '966500000003')->first());
    }

    public function test_fixed_code_is_ignored_in_production(): void
    {
        config(['verification.fixed_code' => '1111']);
        $service = new class(app(NotificationResolver::class)) extends VerificationService
        {
            public function code(): string
            {
                return $this->generateCode();
            }
        };

        $this->assertSame('1111', $service->code());

        $this->app['env'] = 'production';
        $this->assertNotSame('1111', $service->code());
        $this->assertMatchesRegularExpression('/^\d{6}$/', $service->code());
    }

    private function expectedFailure(callable $call, string $name): void
    {
        try {
            $call();
            $this->fail("Driver '{$name}' should be refused in production.");
        } catch (SmsDriverUnavailable) {
            $this->assertTrue(true);
        }
    }
}

final class AcmeTestDriver implements SmsDriver
{
    public function __construct(private array $config) {}

    public function send(string $phone, string $message): SmsResult
    {
        return SmsResult::sent('acme_'.$this->config['key']);
    }
}
