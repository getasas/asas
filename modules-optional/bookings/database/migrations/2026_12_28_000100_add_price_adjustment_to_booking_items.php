<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a pricing module (offers) took off a line. price_minor stays the net the customer pays before VAT.
        Schema::table('booking_items', function (Blueprint $table) {
            $table->unsignedBigInteger('list_price_minor')->nullable()->after('price_minor'); // the service's own price when booked; null = no adjustment
            $table->unsignedBigInteger('discount_minor')->default(0)->after('list_price_minor');
            $table->string('pricing_ref', 40)->nullable()->after('discount_minor');           // for example "offer:12"
        });
    }

    public function down(): void
    {
        Schema::table('booking_items', function (Blueprint $table) {
            $table->dropColumn(['list_price_minor', 'discount_minor', 'pricing_ref']);
        });
    }
};
