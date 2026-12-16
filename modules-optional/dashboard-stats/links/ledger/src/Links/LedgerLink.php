<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Links;

use Modules\DashboardStats\Context;
use Modules\DashboardStats\LedgerStats;
use Modules\DashboardStats\Metric;
use Modules\DashboardStats\MetricRegistry;
use Modules\Ledger\AccountType;
use Modules\Ledger\Platform;

/**
 * dashboard-stats + ledger link: the platform's money for a period, read from the ledger and nowhere else.
 *
 *   gross_sales  what customers paid (receivable debited by a paid payment, split or not)
 *   refunds      what was refunded to customers in the period (posted in the period, whatever sale it was)
 *   commission   the platform's commission, net of refund reversals
 *   sales        the platform's own sales (payments with no provider split), net of refunds
 *   vat          VAT payable on the commission and own sales, net of refund reversals
 *
 * Without the payments module nothing posts these kinds, so the numbers read 0.
 */
final class LedgerLink
{
    /** Entry kinds payments posts for a payment that became paid. */
    public const PAID = ['payment.paid', 'payment.paid_split', 'payment.paid_commission'];

    public const REFUNDED = ['payment.refunded'];

    public static function register(MetricRegistry $registry): void
    {
        $platform = [[Platform::TYPE, Platform::ID]];

        $registry->add(new Metric('ledger.gross_sales', ['ar' => 'إجمالي المبيعات', 'en' => 'Gross sales'], Metric::ADMIN, Metric::MONEY,
            fn (Context $c): int => app(LedgerStats::class)->oneSide(AccountType::RECEIVABLE, $platform, 'debit', $c->period, self::PAID),
            fn (Context $c): array => app(LedgerStats::class)->rows(AccountType::RECEIVABLE, $platform, false, $c->period, self::PAID, 'debit')));

        $registry->add(new Metric('ledger.refunds', ['ar' => 'المبالغ المستردة', 'en' => 'Refunds'], Metric::ADMIN, Metric::MONEY,
            fn (Context $c): int => app(LedgerStats::class)->oneSide(AccountType::RECEIVABLE, $platform, 'credit', $c->period, self::REFUNDED),
            fn (Context $c): array => app(LedgerStats::class)->rows(AccountType::RECEIVABLE, $platform, true, $c->period, self::REFUNDED, 'credit')));

        foreach (['commission' => [AccountType::COMMISSION, 'عمولة المنصة', 'Commission'], 'sales' => ['sales', 'مبيعات المنصة', 'Platform sales'], 'vat' => [AccountType::VAT_PAYABLE, 'ضريبة القيمة المضافة', 'VAT']] as $key => [$type, $ar, $en]) {
            $registry->add(new Metric("ledger.{$key}", ['ar' => $ar, 'en' => $en], Metric::ADMIN, Metric::MONEY,
                fn (Context $c): int => app(LedgerStats::class)->net($type, $platform, true, $c->period),
                fn (Context $c): array => app(LedgerStats::class)->rows($type, $platform, true, $c->period)));
        }
    }
}
