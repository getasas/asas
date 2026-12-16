<?php

declare(strict_types=1);

namespace Modules\DemoData\Links;

use App\Enums\UserType;
use Modules\DemoData\Contracts\DemoLink;
use Modules\DemoData\DemoContext;

/**
 * Core (identity is always there): three customers. When no super admin exists (identity seeds its sample admin only
 * in local and testing), a demo admin is made, so the providers and offers can be approved.
 */
final class AccountsDemo implements DemoLink
{
    public function name(): string
    {
        return 'identity';
    }

    public function run(DemoContext $demo): void
    {
        $demo->account('customer1', 'customer', 'سارة العتيبي', '551000101', 'female');
        $demo->account('customer2', 'customer', 'فهد القحطاني', '551000102');
        $demo->account('customer3', 'customer', 'نورة الشمري', '551000103', 'female');

        if ($demo->admin === null) {
            $demo->admin = $demo->account('admin', 'admin', 'مدير تجريبي', '551000100', type: UserType::SUPER_ADMIN);
        }

        $demo->note('3 customers (customer1 to customer3@'.config('demo-data.email_domain', 'demo.test').').');
    }
}
