<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 0.2.0: a webhook event is claimed before it runs (received -> processing -> processed, or failed and run again
 * by the gateway's next delivery). Rows stored before were all handled, so they start as `processed`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_events', function (Blueprint $table) {
            $table->string('status', 20)->default('processed');
            $table->string('error', 500)->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payment_events', function (Blueprint $table) {
            $table->dropColumn(['status', 'error', 'updated_at']);
        });
    }
};
