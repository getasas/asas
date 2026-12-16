<?php

declare(strict_types=1);

namespace Modules\Coupons;

use App\Support\Modules\ModuleServiceProvider;
use Modules\Coupons\Exceptions\CouponsMisconfigured;
use Modules\Coupons\Links\BookingsLink;
use Modules\Coupons\Links\SubscriptionsLink;
use Modules\Coupons\Support\CouponTargets;
use Modules\Ledger\AccountType;

class CouponsServiceProvider extends ModuleServiceProvider
{
    /** Memo accounts of the platform: what it paid for coupons, and the other side of each entry. */
    public const DISCOUNTS = 'coupon_discounts';

    public const DISCOUNTS_CONTRA = 'coupon_discounts_contra';

    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'coupons';
    }

    public function register(): void
    {
        parent::register();

        // What a code can apply to. Each link (and a project's own code) registers its name.
        $this->app->singleton(CouponTargets::class);
    }

    public function boot(): void
    {
        $this->assertOptions();

        parent::boot();

        AccountType::register(self::DISCOUNTS, AccountType::DEBIT, 'discounts the platform paid through coupons (VAT included)');
        AccountType::register(self::DISCOUNTS_CONTRA, AccountType::CREDIT, 'the other side of coupon_discounts: a record, not money owed');

        // Each link is copied in only when its module is installed. Binding in boot() replaces that module's refusing default.
        foreach ([BookingsLink::class, SubscriptionsLink::class] as $link) {
            if (class_exists($link)) {
                $link::register();
            }
        }
    }

    /** Refused at boot, with the reason: an option value that cannot work. */
    private function assertOptions(): void
    {
        foreach (['funded_by' => ['platform', 'provider'], 'stacking' => ['off', 'on']] as $key => $allowed) {
            $value = (string) config("coupons.{$key}");

            if (! in_array($value, $allowed, true)) {
                throw new CouponsMisconfigured('COUPONS_'.strtoupper($key).' must be one of '.implode(', ', $allowed)." (got [{$value}]).");
            }
        }
    }
}
