<?php

declare(strict_types=1);

return [
    /* sms:prune deletes delivery log rows older than this many days. */
    'prune_after_days' => (int) env('SMS_DELIVERIES_PRUNE_AFTER_DAYS', 90),

    /* Active driver: log | fake | any key of `drivers` below. `log` and `fake` are refused when the app runs in production. */
    'driver' => env('SMS_DRIVER', 'log'),

    /* Country code added to local numbers (0512...) by drivers that need international digits. */
    'default_country_code' => env('SMS_DEFAULT_COUNTRY_CODE', '966'),

    /*
     * Add a provider (about 30 lines):
     *
     *   1. Create app/Infrastructure/Sms/Drivers/<Name>SmsDriver.php:
     *
     *        final class UnifonicSmsDriver implements \App\Contracts\Sms\SmsDriver
     *        {
     *            public function __construct(private array $config) {}
     *
     *            public function send(string $phone, string $message): SmsResult
     *            {
     *                $r = Http::asForm()->post($this->config['url'], [...credentials, 'Recipient' => $phone, 'Body' => $message]);
     *
     *                return $r->successful() ? SmsResult::sent($r->json('data.MessageID')) : SmsResult::failed($r->body());
     *            }
     *        }
     *
     *   2. List it below, set SMS_DRIVER=unifonic and the keys in .env.
     *   3. Test it with Http::fake(). In other tests use app(SmsManager::class)->fake() (see tests/Feature/SmsDriverTest.php).
     *
     * The constructor receives this config array as `$config`. Never log the full phone: use PhoneMask::mask().
     */
    'drivers' => [
        /* Taqnyat (Saudi, CST-licensed): SMS_DRIVER=taqnyat. The sender name must be registered with CST. */
        'taqnyat' => [
            'class'    => \App\Infrastructure\Sms\Drivers\TaqnyatSmsDriver::class,
            'base_url' => env('TAQNYAT_BASE_URL', 'https://api.taqnyat.sa'),
            'api_key'  => env('TAQNYAT_API_KEY'),
            'sender'   => env('TAQNYAT_SENDER'),
            'timeout'  => (int) env('TAQNYAT_TIMEOUT', 10),
        ],
    ],
];
