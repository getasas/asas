<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('refunded_amount')->default(0)->after('amount'); // minor units, sum of succeeded refunds
        });

        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->string('reference', 120)->unique(); // our idempotency reference (also sent to the gateway when it takes one)
            $table->unsignedBigInteger('amount'); // minor units
            $table->char('currency', 3);
            $table->string('status', 20)->default('pending'); // pending | succeeded | failed
            $table->string('source', 20)->default('app'); // app: we asked for it; gateway: seen at the gateway (dashboard refund)
            $table->string('gateway_refund_id', 191)->nullable();
            $table->string('reason', 255)->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['payment_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_refunds');

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('refunded_amount');
        });
    }
};
