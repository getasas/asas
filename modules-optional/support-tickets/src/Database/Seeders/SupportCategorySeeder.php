<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\SupportTickets\Models\TicketCategory;

/** One category, so a ticket can be opened on a fresh project. Admins rename it or add their own. */
class SupportCategorySeeder extends Seeder
{
    public function run(): void
    {
        if (TicketCategory::query()->doesntExist()) {
            TicketCategory::query()->create(['name_en' => 'General', 'name_ar' => 'عام', 'is_active' => true, 'sort_order' => 0]);
        }
    }
}
