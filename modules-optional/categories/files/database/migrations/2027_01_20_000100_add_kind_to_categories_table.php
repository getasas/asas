<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lookup lists (categories 0.3.0): one table holds several lists told apart by `kind`. Rows that exist
 * become the `general` list. `sort_order` was a tinyint (a list stopped at 255 items).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('kind', 40)->default('general')->after('id');
            $table->unsignedInteger('sort_order')->default(0)->change();
            $table->index(['kind', 'is_active', 'sort_order'], 'categories_kind_active_order_index');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex('categories_kind_active_order_index');
            $table->dropColumn('kind');
        });
    }
};
