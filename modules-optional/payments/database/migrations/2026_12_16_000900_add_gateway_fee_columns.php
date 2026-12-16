<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The fee the gateway kept on a payment (when it reports one) and who bore it when it was posted (option
 * payments.fees: platform | provider), and the part of it the gateway gave back with a refund. Nullable: no report, no fee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('gateway_fee')->nullable()->after('refunded_amount');
            $table->string('gateway_fee_bearer', 16)->nullable()->after('gateway_fee');
        });

        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->unsignedBigInteger('gateway_fee_returned')->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->dropColumn('gateway_fee_returned');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['gateway_fee', 'gateway_fee_bearer']);
        });
    }
};
