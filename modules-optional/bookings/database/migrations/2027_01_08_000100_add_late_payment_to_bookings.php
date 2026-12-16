<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What became of a payment that succeeded after the system cancelled its booking for want of it (option late-payment). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('late_payment', 10)->nullable()->after('release_pending'); // restored | refunded, decided once under the row lock
            $table->dateTime('restored_at')->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['late_payment', 'restored_at']);
        });
    }
};
