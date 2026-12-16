<?php

namespace Tests\Feature;

use App\Infrastructure\Push\Drivers\FcmPushDriver;
use App\Infrastructure\Push\PushDriverUnavailable;
use App\Infrastructure\Push\PushManager;
use App\Infrastructure\Push\PushMessage;
use App\Infrastructure\Push\PushResult;
use App\Jobs\SendPushJob;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Notifications\GeneralNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Devices\Models\Device;
use RuntimeException;
use Tests\TestCase;

/** Push delivery (notifications.push = fcm), verified with fakes only: no Google call, no key. */
class PushDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private string $credentials;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();

        if (! class_exists(Device::class)) {
            $this->markTestSkipped('Push needs the devices module.');
        }

        Cache::flush();

        $pem = $this->makePrivateKey();
        $this->credentials = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($this->credentials, json_encode([
            'project_id' => 'demo-project', 'client_email' => 'svc@demo-project.iam.gserviceaccount.com', 'private_key' => $pem,
        ]));

        config(['push.driver' => 'fcm', 'push.fcm.credentials_path' => $this->credentials, 'push.fcm.project_id' => null]);
    }

    /** An RSA key for the fake service account; some Windows PHP builds need an explicit openssl.cnf. */
    private function makePrivateKey(): string
    {
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $configs = [null, getenv('OPENSSL_CONF') ?: null, dirname(PHP_BINARY).'/extras/ssl/openssl.cnf'];

        foreach ($configs as $config) {
            if ($config !== null) {
                if (! is_file($config)) {
                    continue;
                }
                $options['config'] = $config;
            }

            $key = @openssl_pkey_new($options);

            if ($key !== false && @openssl_pkey_export($key, $pem, null, $config ? ['config' => $config] : null)) {
                return $pem;
            }
        }

        $this->markTestSkipped('PHP openssl cannot generate a key here (no openssl.cnf).');
    }

    protected function tearDown(): void
    {
        // setUp may skip (no devices module) before the file exists; an error here would leave the test transaction open.
        if (isset($this->credentials)) {
            @unlink($this->credentials);
        }

        parent::tearDown();
    }

    private function user(string $email = 'push@info.com', string $phone = '1099999991'): User
    {
        return User::query()->create([
            'full_name' => 'Push User', 'phone_code' => '20', 'phone' => $phone, 'email' => $email, 'password' => '12345678',
            'user_type' => 'client', 'is_active' => true, 'is_ban' => false, 'gender' => 'male',
        ]);
    }

    private function device(User $user, string $token, string $id = 'd1'): Device
    {
        return Device::query()->create(['user_id' => $user->id, 'device_id' => $id, 'token' => $token, 'type' => 'android']);
    }

    private function fcm(array $send): void
    {
        Http::swap(new HttpFactory); // a fresh fake: stubs of an earlier call would win otherwise
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/*'    => Http::response(...$send),
        ]);
    }

    public function test_with_push_none_nothing_is_added_or_queued(): void
    {
        config(['push.driver' => 'none']);
        Queue::fake();
        $user = $this->user();
        $this->device($user, 'tok-1');

        $this->assertSame(['database'], (new GeneralNotification('hi', ['channels' => ['database']]))->via($user));

        $user->notifyNow(new GeneralNotification('hi', ['channels' => ['database']]));
        Queue::assertNothingPushed();
    }

    public function test_a_notification_queues_one_job_per_device(): void
    {
        Queue::fake();
        $user = $this->user();
        $this->device($user, 'tok-1', 'd1');
        $this->device($user, 'tok-2', 'd2');
        $this->device($this->user('other@info.com', '1099999992'), 'tok-other', 'd3');

        $user->notifyNow(new GeneralNotification('Hello', ['title' => 'Hi', 'channels' => ['database']]));

        Queue::assertPushed(SendPushJob::class, 2);
        Queue::assertPushed(SendPushJob::class, fn (SendPushJob $j) => $j->title === 'Hi' && $j->body === 'Hello');
    }

    public function test_push_rides_along_with_explicit_channels_unless_the_payload_opts_out(): void
    {
        $user = $this->user();

        $this->assertSame(['database', PushChannel::class], (new GeneralNotification('hi', ['channels' => ['database']]))->via($user));
        $this->assertSame(['database'], (new GeneralNotification('hi', ['channels' => ['database'], 'push' => false]))->via($user));
    }

    public function test_only_the_user_model_gets_device_rows_never_another_notifiable_with_the_same_id(): void
    {
        Queue::fake();
        $user = $this->user();
        $this->device($user, 'tok-1');

        $stranger = new class
        {
            public function getKey(): int
            {
                return 1; // the same id as the user, in another table
            }
        };

        (new PushChannel)->send($stranger, new GeneralNotification('Hello'));
        Queue::assertNothingPushed();

        (new PushChannel)->send($user, new GeneralNotification('Hello'));
        Queue::assertPushed(SendPushJob::class, 1);
    }

    public function test_the_job_sends_through_the_fake_driver(): void
    {
        $fake   = app(PushManager::class)->fake();
        $device = $this->device($this->user(), 'tok-1');

        app()->call([new SendPushJob($device->id, 'Hi', 'Hello'), 'handle']);

        $fake->assertSentTo('tok-1', 'Hello');
    }

    public function test_an_unregistered_token_deletes_the_device_only(): void
    {
        $fake         = app(PushManager::class)->fake();
        $fake->answer = PushResult::invalidToken('gone');
        $user         = $this->user();
        $gone         = $this->device($user, 'tok-1', 'd1');
        $kept         = $this->device($user, 'tok-2', 'd2');

        app()->call([new SendPushJob($gone->id, 'Hi', 'x'), 'handle']);

        $this->assertNull(Device::find($gone->id));
        $this->assertNotNull(Device::find($kept->id));
    }

    public function test_a_plain_failure_keeps_the_device_and_a_retryable_one_throws(): void
    {
        $fake   = app(PushManager::class)->fake();
        $device = $this->device($this->user(), 'tok-1');

        $fake->answer = PushResult::failed('bad payload');
        app()->call([new SendPushJob($device->id, 'Hi', 'x'), 'handle']);
        $this->assertNotNull(Device::find($device->id));

        $fake->answer = PushResult::retry('busy');
        $this->expectException(RuntimeException::class);
        app()->call([new SendPushJob($device->id, 'Hi', 'x'), 'handle']);
    }

    public function test_fcm_exchanges_a_signed_jwt_then_sends_the_message(): void
    {
        $this->fcm([['name' => 'projects/demo-project/messages/0:1'], 200]);

        $result = (new FcmPushDriver(config('push.fcm')))->send('tok-1', new PushMessage('Hi', 'Hello', ['scenario' => 'x']));

        $this->assertTrue($result->ok);
        $this->assertSame('projects/demo-project/messages/0:1', $result->messageId);

        Http::assertSent(function (Request $r): bool {
            if ($r->url() !== 'https://oauth2.googleapis.com/token') {
                return false;
            }
            [$h, $c] = array_map(fn ($p) => json_decode(base64_decode(strtr($p, '-_', '+/')), true), array_slice(explode('.', $r['assertion']), 0, 2));

            return $r['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && $h['alg'] === 'RS256'
                && $c['iss'] === 'svc@demo-project.iam.gserviceaccount.com'
                && $c['scope'] === 'https://www.googleapis.com/auth/firebase.messaging'
                && $c['exp'] - $c['iat'] === 3600;
        });
        Http::assertSent(fn (Request $r): bool => $r->url() === 'https://fcm.googleapis.com/v1/projects/demo-project/messages:send'
            && $r->header('Authorization') === ['Bearer ya29.test']
            && $r['message']['token'] === 'tok-1'
            && $r['message']['notification'] === ['title' => 'Hi', 'body' => 'Hello']
            && (array) $r['message']['data'] === ['scenario' => 'x']
            && $r['validate_only'] === false);
    }

    public function test_the_access_token_is_cached_between_sends(): void
    {
        $this->fcm([['name' => 'n'], 200]);
        $driver = new FcmPushDriver(config('push.fcm'));

        $driver->send('a', new PushMessage('t', 'b'));
        $driver->send('b', new PushMessage('t', 'b'));

        Http::assertSentCount(3); // one token exchange, two sends
    }

    public function test_only_the_unregistered_error_code_marks_a_token_invalid(): void
    {
        $driver = new FcmPushDriver(config('push.fcm'));

        $this->fcm([['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404]);
        $this->assertTrue($driver->send('t', new PushMessage('t', 'b'))->invalidToken);

        // A 404 for another reason (wrong project id) must not delete anything.
        $this->fcm([['error' => ['status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.']], 404]);
        $result = $driver->send('t', new PushMessage('t', 'b'));
        $this->assertFalse($result->invalidToken);
        $this->assertFalse($result->retryable);

        $this->fcm([['error' => ['status' => 'INVALID_ARGUMENT']], 400]);
        $this->assertFalse($driver->send('t', new PushMessage('t', 'b'))->invalidToken);
    }

    public function test_throttling_and_outages_retry_and_a_401_drops_the_cached_token(): void
    {
        $driver = new FcmPushDriver(config('push.fcm'));

        $this->fcm([['error' => ['status' => 'UNAVAILABLE']], 503]);
        $this->assertTrue($driver->send('t', new PushMessage('t', 'b'))->retryable);

        $this->fcm([['error' => ['status' => 'RESOURCE_EXHAUSTED']], 429]);
        $this->assertTrue($driver->send('t', new PushMessage('t', 'b'))->retryable);

        $this->fcm([['error' => ['status' => 'UNAUTHENTICATED']], 401]);
        $this->assertTrue($driver->send('t', new PushMessage('t', 'b'))->retryable);
        $this->assertNull(Cache::get('push.fcm.access_token'));
    }

    public function test_a_broken_setup_fails_loudly(): void
    {
        config(['push.fcm.credentials_path' => null]);
        Http::fake();

        $this->expectException(PushDriverUnavailable::class);

        try {
            (new FcmPushDriver(config('push.fcm')))->send('t', new PushMessage('t', 'b'));
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_google_refusing_the_account_is_reported(): void
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->expectException(PushDriverUnavailable::class);
        (new FcmPushDriver(config('push.fcm')))->send('t', new PushMessage('t', 'b'));
    }

    public function test_push_check_reports_the_setup(): void
    {
        $this->fcm([['name' => 'validated'], 200]);

        $this->artisan('push:check', ['token' => 'tok-1'])->expectsOutputToContain('validated')->assertSuccessful();
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), 'messages:send') && $r['validate_only'] === true);

        config(['push.driver' => 'none']);
        $this->artisan('push:check')->assertFailed();
    }
}
