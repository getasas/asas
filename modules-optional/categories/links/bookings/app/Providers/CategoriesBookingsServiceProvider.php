<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Categories\CategoryUsage;
use Illuminate\Support\ServiceProvider;

/**
 * categories + bookings: a service of a provider may carry an item of the `general` list as its category, so
 * an item that a service uses is not deleted. Registered by folder, so it arrives with the link.
 */
class CategoriesBookingsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        CategoryUsage::column('booking_services', 'category_id', 'general');
    }
}
