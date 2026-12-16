<?php

declare(strict_types=1);

namespace Modules\Payments\Services;

use Modules\Payments\Contracts\GatewayDriver;
use Modules\Payments\Drivers\HyperPayDriver;
use Modules\Payments\Drivers\MoyasarDriver;
use Modules\Payments\Drivers\PayTabsDriver;
use Modules\Payments\Drivers\StripeDriver;
use Modules\Payments\Drivers\StubDriver;
use Modules\Payments\Drivers\TapDriver;
use Modules\Payments\Enums\Feature;
use Modules\Payments\Exceptions\DriverUnavailable;
use Modules\Payments\Exceptions\NotSupported;

/**
 * Resolves a driver by name (default: config payments.driver).
 * Production rules: the stub never runs, and a real driver runs only when its `tested` flag is on.
 */
class GatewayManager
{
    public const DRIVERS = [
        'stub'     => StubDriver::class,
        'moyasar'  => MoyasarDriver::class,
        'tap'      => TapDriver::class,
        'hyperpay' => HyperPayDriver::class,
        'paytabs'  => PayTabsDriver::class,
        'stripe'   => StripeDriver::class,
    ];

    /** @var array<string, GatewayDriver> */
    private array $resolved = [];

    /**
     * The driver, checked for one feature: it must implement it (else NotSupported) and, in production,
     * the driver and feature pair must be marked tested (else DriverUnavailable).
     */
    public function driver(?string $name = null, Feature $feature = Feature::Pay): GatewayDriver
    {
        $name = strtolower($name ?? (string) config('payments.driver'));

        if (! isset(self::DRIVERS[$name])) {
            throw new DriverUnavailable("Unknown payment driver [{$name}].");
        }

        if ($name !== 'stub' && app()->isProduction() && ! self::isTested($name, $feature)) {
            throw new DriverUnavailable("Driver [{$name}] feature [{$feature->value}] is not marked tested; add {$name}:{$feature->value} to PAYMENTS_TESTED after a real sandbox run.");
        }

        $driver = $this->resolved[$name] ??= $name === 'stub'
            ? new StubDriver
            : new (self::DRIVERS[$name])((array) config("payments.drivers.{$name}", []));

        if (! $driver->supports($feature)) {
            throw new NotSupported(match ($feature) {
                Feature::Pay         => __('Pay'),
                Feature::Refund      => __('Refund'),
                Feature::Capture     => __('Capture'),
                Feature::Split       => __('Split'),
                Feature::ChargeSaved => __('Charging a saved card'),
            });
        }

        return $driver;
    }

    /** Whether a driver implements a feature, read from its class without building it. */
    public static function driverSupports(string $driver, Feature $feature): bool
    {
        $class = self::DRIVERS[strtolower($driver)] ?? null;

        return $class !== null && in_array($feature->value, $class::FEATURES, true);
    }

    /**
     * Install options the chosen driver cannot honour. Checked at boot (so the installer's first artisan run fails
     * loudly) and before every new payment: an option is never silently ignored.
     *
     * @return list<string>
     */
    public static function configErrors(?string $driver = null): array
    {
        $driver  = strtolower($driver ?? (string) config('payments.driver'));
        $capture = (string) config('payments.capture', 'auto');
        $errors  = [];

        if (! isset(self::DRIVERS[$driver])) {
            return ["PAYMENTS_DRIVER `{$driver}` is not a payment driver (".implode(', ', array_keys(self::DRIVERS)).').'];
        }

        if (! in_array($capture, ['auto', 'manual'], true)) {
            $errors[] = "PAYMENTS_CAPTURE must be auto or manual, not `{$capture}`.";
        } elseif ($capture === 'manual' && ! self::driverSupports($driver, Feature::Capture)) {
            $errors[] = 'PAYMENTS_CAPTURE=manual needs a driver that can authorize and capture ('.implode(', ', self::driversWith(Feature::Capture))."); `{$driver}` cannot. Set PAYMENTS_CAPTURE=auto or change PAYMENTS_DRIVER.";
        }

        $split = (string) config('payments.split', 'off');

        if (! in_array($split, ['off', 'on'], true)) {
            $errors[] = "PAYMENTS_SPLIT must be off or on, not `{$split}`.";
        } elseif ($split === 'on' && ! self::driverSupports($driver, Feature::Split)) {
            $errors[] = 'PAYMENTS_SPLIT=on needs a gateway that splits the payment and pays each destination itself ('
                .implode(', ', array_diff(self::driversWith(Feature::Split), ['stub'])).'); '.(self::NO_SPLIT_REASONS[$driver] ?? "`{$driver}` cannot.")
                .' Set PAYMENTS_DRIVER=tap or PAYMENTS_SPLIT=off.';
        }

        $cards = (string) config('payments.saved_cards', 'off');

        if (! in_array($cards, ['off', 'on'], true)) {
            $errors[] = "PAYMENTS_SAVED_CARDS must be off or on, not `{$cards}`.";
        } elseif ($cards === 'on' && ! self::driverSupports($driver, Feature::ChargeSaved)) {
            $errors[] = 'PAYMENTS_SAVED_CARDS=on needs a driver that can charge a saved card ('.implode(', ', self::driversWith(Feature::ChargeSaved))."); `{$driver}` cannot. Set PAYMENTS_SAVED_CARDS=off or change PAYMENTS_DRIVER.";
        }

        $fees = (string) config('payments.fees', 'platform');

        if (! in_array($fees, ['platform', 'provider'], true)) {
            $errors[] = "PAYMENTS_FEES must be platform or provider, not `{$fees}`.";
        } elseif ($fees === 'provider' && $driver === 'tap') {
            // Tap pays each destination its whole share and takes its fee from the platform's part, and the fee is not known
            // when the charge is made: the provider could only owe it afterwards, on every charge (lead, 2026-12-13).
            $errors[] = 'PAYMENTS_FEES=provider is refused with Tap: Tap takes its fee from the platform\'s part and pays each provider its whole share. Set PAYMENTS_FEES=platform (a provider-borne fee is a higher commission rate).';
        }

        return $errors;
    }

    /** Why a driver has no split, for the boot message. */
    private const NO_SPLIT_REASONS = [
        'moyasar'  => '`moyasar` offers payouts only: the money would land in the platform account first, and the platform does not hold others\' money.',
        'hyperpay' => '`hyperpay` has no split in the kit until HyperPay confirms one (docs or sales).',
    ];

    /** @return list<string> */
    public static function driversWith(Feature $feature): array
    {
        return array_values(array_filter(array_keys(self::DRIVERS), fn (string $name) => self::driverSupports($name, $feature)));
    }

    /**
     * PAYMENTS_TESTED lists `driver:feature` pairs proven against the gateway's sandbox (moyasar:pay,moyasar:refund).
     * The older per-driver flag (MOYASAR_TESTED=true) still counts, for `pay` only.
     */
    public static function isTested(string $driver, Feature $feature): bool
    {
        $listed = array_map(fn ($pair) => strtolower(trim($pair)), explode(',', (string) config('payments.tested', '')));

        return in_array("{$driver}:{$feature->value}", $listed, true)
            || ($feature === Feature::Pay && (bool) config("payments.drivers.{$driver}.tested"));
    }

    /** Forget cached drivers (config changed at runtime, tests). */
    public function flush(): void
    {
        $this->resolved = [];
    }
}
