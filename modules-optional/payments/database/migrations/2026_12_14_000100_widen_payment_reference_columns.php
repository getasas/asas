<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The payment and refund references were 120 characters, the ledger's idempotency keys 191: one kit-wide limit now
 * (Modules\Payments\Support\Reference::MAX = 191). A longer reference is refused by the service with a clear error
 * before it reaches the database (MySQL would give a 500; sqlite does not check the length). New projects only:
 * there is no upgrade path for projects built on payments 0.6.x.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('reference', 191)->change();
        });

        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->string('reference', 191)->change();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('reference', 120)->change();
        });

        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->string('reference', 120)->change();
        });
    }
};
