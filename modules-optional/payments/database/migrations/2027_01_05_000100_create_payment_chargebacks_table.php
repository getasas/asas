<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chargebacks (disputes the platform lost at the gateway), recorded by an admin from the gateway's dispute report:
 * the gateway takes the money back from the platform (Tap: "the liability will be on the marketplace"). The amount
 * taken back is no longer refundable, so `charged_back_amount` sits next to `refunded_amount` on the payment and on
 * each split. `reference` is the gateway's dispute id: the same dispute is never recorded twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('charged_back_amount')->default(0)->after('refunded_amount');
        });

        Schema::table('payment_splits', function (Blueprint $table) {
            $table->unsignedBigInteger('charged_back_amount')->default(0)->after('refunded_amount');
        });

        Schema::create('payment_chargebacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->string('reference', 120)->unique(); // the gateway's dispute id
            $table->unsignedBigInteger('amount'); // minor units taken back from the platform
            $table->unsignedBigInteger('fee')->default(0); // the gateway's chargeback fee, borne by the platform
            $table->char('currency', 3);
            $table->json('splits')->nullable(); // [{destination, amount}]: each provider's share, owed to the platform
            $table->string('status', 20)->default('lost'); // lost | won
            $table->string('reason', 255)->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->unsignedBigInteger('won_by')->nullable();
            $table->timestamp('won_at')->nullable();
            $table->timestamps();

            $table->index(['payment_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_chargebacks');

        Schema::table('payment_splits', function (Blueprint $table) {
            $table->dropColumn('charged_back_amount');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('charged_back_amount');
        });
    }
};
