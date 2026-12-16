<?php

declare(strict_types=1);

namespace App\Infrastructure\Push\Drivers;

use App\Contracts\Push\PushDriver;
use App\Infrastructure\Push\PushDriverUnavailable;
use App\Infrastructure\Push\PushMessage;
use App\Infrastructure\Push\PushResult;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Firebase Cloud Messaging HTTP v1 through a service account: a signed JWT is exchanged for an access token
 * (cached 50 minutes), then one POST per device token. No Firebase package.
 *
 * Verified in this kit with Http::fake only. Run `php artisan push:check` once with the real service account
 * before go-live.
 *
 * Only the FCM error code UNREGISTERED marks a token invalid. Throttling and outages (429, 5xx) are retryable.
 * A 401 drops the cached access token and retries. Everything else is a plain failure; no device is deleted for it.
 */
final class FcmPushDriver implements PushDriver
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const CACHE_KEY = 'push.fcm.access_token';

    /** @var array<string, mixed>|null */
    private ?array $account = null;

    /** @param array<string, mixed> $config config('push.fcm') */
    public function __construct(private readonly array $config) {}

    public function send(string $token, PushMessage $message, bool $validateOnly = false): PushResult
    {
        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 10))
            ->post('https://fcm.googleapis.com/v1/projects/'.$this->projectId().'/messages:send', [
                'validate_only' => $validateOnly,
                'message'       => [
                    'token'        => $token,
                    'notification' => ['title' => $message->title, 'body' => $message->body],
                    'data'         => (object) array_map(fn ($v) => (string) $v, $message->data),
                ],
            ]);

        return $this->interpret($response);
    }

    /** Fetch an access token (used by push:check to prove the service account works without sending). */
    public function accessToken(): string
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $account  = $this->account();
        $response = Http::asForm()->timeout((int) ($this->config['timeout'] ?? 10))->post(self::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $this->jwt($account),
        ]);

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new PushDriverUnavailable('Google refused the service account (HTTP '.$response->status().'): check FCM_CREDENTIALS_PATH.');
        }

        Cache::put(self::CACHE_KEY, $token, now()->addMinutes(50));

        return $token;
    }

    private function interpret(Response $response): PushResult
    {
        if ($response->successful()) {
            return PushResult::sent((string) $response->json('name'));
        }

        $status = $response->status();
        $code   = $this->errorCode($response);

        if ($code === 'UNREGISTERED') {
            return PushResult::invalidToken('FCM: token is unregistered.');
        }

        if ($status === 401) {
            Cache::forget(self::CACHE_KEY);

            return PushResult::retry('FCM: access token rejected (HTTP 401); a fresh one will be requested.');
        }

        if ($status === 429 || $status >= 500) {
            return PushResult::retry("FCM: temporary failure (HTTP {$status}".($code ? ", {$code}" : '').').');
        }

        return PushResult::failed("FCM refused the message (HTTP {$status}".($code ? ", {$code}" : '').').');
    }

    private function errorCode(Response $response): ?string
    {
        foreach ((array) $response->json('error.details', []) as $detail) {
            if (is_array($detail) && isset($detail['errorCode'])) {
                return (string) $detail['errorCode'];
            }
        }

        $status = $response->json('error.status');

        return is_string($status) ? $status : null;
    }

    /** @param array<string, mixed> $account */
    private function jwt(array $account): string
    {
        if (! function_exists('openssl_sign')) {
            throw new PushDriverUnavailable('The PHP openssl extension is required for FCM.');
        }

        $now     = time();
        $encode  = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $payload = $encode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']))
            .'.'.$encode((string) json_encode([
                'iss'   => $account['client_email'],
                'scope' => self::SCOPE,
                'aud'   => self::TOKEN_URL,
                'iat'   => $now,
                'exp'   => $now + 3600,
            ]));

        $signature = '';

        if (! openssl_sign($payload, $signature, (string) $account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new PushDriverUnavailable('The service account private key could not sign (is private_key intact in the JSON file?).');
        }

        return $payload.'.'.$encode($signature);
    }

    /** @return array<string, mixed> */
    private function account(): array
    {
        if ($this->account !== null) {
            return $this->account;
        }

        $path = (string) ($this->config['credentials_path'] ?? '');

        if ($path === '' || ! is_file($path)) {
            throw new PushDriverUnavailable('FCM_CREDENTIALS_PATH must point to the Firebase service-account JSON file.');
        }

        $json = json_decode((string) file_get_contents($path), true);

        if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            throw new PushDriverUnavailable('The service-account file has no client_email or private_key.');
        }

        return $this->account = $json;
    }

    private function projectId(): string
    {
        $id = (string) (($this->config['project_id'] ?? null) ?: ($this->account()['project_id'] ?? ''));

        if ($id === '') {
            throw new PushDriverUnavailable('Set FCM_PROJECT_ID, or use a service-account file that has project_id.');
        }

        return $id;
    }
}
