<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Support\Auth\PermissionSync;
use Illuminate\Database\Seeder;

/**
 * Permissions come from the routes (see PermissionSync), never from a hand-kept list.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionSync::class)->sync();
    }
}
