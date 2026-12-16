<?php

declare(strict_types=1);

namespace Modules\Payments\Drivers;

use App\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Modules\Payments\Contracts\GatewayDriver;
use Modules\Payments\Enums\Feature;
use Modules\Payments\Exceptions\DriverUnavailable;
use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Exceptions\NotSupported;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentCard;
use Modules\Payments\Models\PaymentRefund;
use Modules\Payments\Support\PayloadScrubber;
use Modules\Payments\Support\PaymentResult;
use Modules\Payments\Support\RefundResult;
use OverflowException;

/**
 * Shared plumbing for the Http-based drivers. Subclasses stay small: build the request, map the status.
 * No vendor SDKs; every call is a plain Laravel Http request, so Http::fake covers it in tests.
 */
abstract class AbstractDriver implements GatewayDriver
{
    /** @param array<string, mixed> $config */
    public function __construct(protected readonly array $config) {}

    public function confirmsByFetch(): bool
    {
        return true;
    }

    /** Feature values this driver implements; read without building the driver (boot checks). Every driver pays. */
    public const FEATURES = ['pay'];

    public function supports(Feature $feature): bool
    {
        return in_array($feature->value, static::FEATURES, true);
    }

    public function capture(Payment $payment): PaymentResult
    {
        throw new NotSupported(__('Capture'));
    }

    public function void(Payment $payment): PaymentResult
    {
        throw new NotSupported(__('Void'));
    }

    /** True when this payment must only be authorized now (payments.capture = manual). */
    protected function manualCapture(): bool
    {
        return config('payments.capture') === 'manual';
    }

    public function refund(Payment $payment, PaymentRefund $refund): RefundResult
    {
        throw new NotSupported(__('Refund'));
    }

    public function fetchRefund(Payment $payment, PaymentRefund $refund): ?RefundResult
    {
        return null;
    }

    public function chargeSaved(Payment $payment, PaymentCard $card): PaymentResult
    {
        throw new NotSupported(__('Charging a saved card'));
    }

    /** A required config value, or DriverUnavailable (the driver is selected but not configured). */
    protected function required(string $key): string
    {
        $value = $this->config[$key] ?? null;

        if (! is_string($value) || $value === '') {
            throw new DriverUnavailable("{$this->name()}: config [{$key}] is empty");
        }

        return $value;
    }

    protected function baseUrl(): string
    {
        return rtrim($this->required('base_url'), '/');
    }

    protected function client(): PendingRequest
    {
        return Http::acceptJson()->timeout(20);
    }

    /**
     * Send a request and return the decoded JSON body.
     *
     * @param  array<string, mixed>  $data  query for GET, body otherwise
     * @return array<string, mixed>
     */
    protected function send(PendingRequest $client, string $method, string $url, array $data = [], bool $form = false, bool $tolerateError = false): array
    {
        try {
            $response = match (true) {
                $method === 'GET' => $client->get($url, $data),
                $form             => $client->asForm()->post($url, $data),
                default           => $client->asJson()->post($url, $data),
            };
        } catch (ConnectionException $e) {
            throw new GatewayError($this->name(), $e->getMessage());
        }

        $json = $response->json();

        if (! is_array($json) || ($response->failed() && ! $tolerateError)) {
            // The message reaches logs and error trackers: a JSON body is masked first, a non-JSON body is not echoed.
            $excerpt = is_array($json) ? (string) json_encode(PayloadScrubber::mask($json), JSON_UNESCAPED_UNICODE) : '(non-JSON body)';

            // A 2xx we cannot read is reported without a status, so it counts as in doubt: the gateway may have acted.
            throw new GatewayError($this->name(), "HTTP {$response->status()} ".mb_substr($excerpt, 0, 300), $response->failed() ? $response->status() : null);
        }

        return $json;
    }

    /** Our own webhook URL, handed to the gateway. */
    protected function webhookUrl(): string
    {
        return route('webhooks.payments', ['driver' => $this->name()]);
    }

    protected function returnUrl(): string
    {
        return (string) config('payments.return_url');
    }

    /** Money from a gateway's minor-unit integer, or null when the field is missing or unusable. */
    protected function minorMoney(mixed $minor, mixed $currency): ?Money
    {
        if (! is_numeric($minor) || ! is_string($currency) || $currency === '') {
            return null;
        }

        try {
            return Money::ofMinor((int) $minor, $currency);
        } catch (InvalidArgumentException|OverflowException) {
            return null;
        }
    }

    /** Money from a gateway's major-unit amount ("12.50" or 12.5), or null when missing or unusable. */
    protected function majorMoney(mixed $major, mixed $currency): ?Money
    {
        if (! is_numeric($major) || ! is_string($currency) || $currency === '') {
            return null;
        }

        try {
            return Money::fromMajor(is_float($major) ? rtrim(rtrim(number_format($major, 6, '.', ''), '0'), '.') : (string) $major, $currency);
        } catch (InvalidArgumentException|OverflowException) {
            return null;
        }
    }
}
