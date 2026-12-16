<?php

declare(strict_types=1);

namespace App\Infrastructure\Sms\Drivers;

use App\Contracts\Sms\SmsDriver;
use App\Infrastructure\Sms\PhoneNumber;
use App\Infrastructure\Sms\SmsDriverUnavailable;
use App\Infrastructure\Sms\SmsResult;
use App\Infrastructure\Sms\SmsTemporaryFailure;
use Illuminate\Support\Facades\Http;

/**
 * Taqnyat (api.taqnyat.sa), a CST-licensed Saudi gateway. Bearer token, one JSON call.
 *
 * Ported from a past project; verified in this kit with Http::fake only. Run `php artisan sms:test <phone>`
 * once with real credentials before go-live.
 *
 * A refusal by the provider (4xx) returns SmsResult::failed() (its own code, never its body, which echoes the number
 * and the message). Temporary failures throw so a queued job can retry: a network error, and HTTP 429 or 5xx
 * (SmsTemporaryFailure). Missing credentials throw SmsDriverUnavailable.
 */
final class TaqnyatSmsDriver implements SmsDriver
{
    /** @param array<string, mixed> $config the entry of config('sms.drivers.taqnyat') */
    public function __construct(private readonly array $config) {}

    public function send(string $phone, string $message): SmsResult
    {
        $key    = (string) ($this->config['api_key'] ?? '');
        $sender = (string) ($this->config['sender'] ?? '');

        if ($key === '' || $sender === '') {
            throw new SmsDriverUnavailable('TAQNYAT_API_KEY and TAQNYAT_SENDER must be set (the sender name must be registered with CST).');
        }

        $response = Http::baseUrl((string) ($this->config['base_url'] ?? 'https://api.taqnyat.sa'))
            ->withToken($key)
            ->acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 10))
            ->post('/v1/messages', [
                'recipients' => [self::normalize($phone, (string) config('sms.default_country_code', '966'))],
                'body'       => $message,
                'sender'     => $sender,
            ]);

        if ($response->status() === 429 || $response->serverError()) {
            // Never the body: it echoes the number and the message.
            throw new SmsTemporaryFailure('Taqnyat is throttling or down (HTTP '.$response->status().').');
        }

        if ($response->failed()) {
            $code = $response->json('statusCode') ?? $response->json('code') ?? $response->status();

            return SmsResult::failed('Taqnyat refused the message (HTTP '.$response->status().', code '.$code.').');
        }

        $id = $response->json('messageId');

        return SmsResult::sent($id === null ? null : (string) $id);
    }

    /**
     * International digits as Taqnyat wants them (see PhoneNumber::international). The sender already hands over
     * "+<country><number>"; this is the guard for a direct call: "+" and "00" numbers keep their code, digits that
     * already start with the default code and have a plausible length are not prefixed again, and a local number
     * ("0512...", "512...") gets the default code.
     */
    public static function normalize(string $number, string $countryCode = '966'): string
    {
        return ltrim(PhoneNumber::international($number, null, $countryCode), '+');
    }
}
