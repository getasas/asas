<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // payments.split = on: who gets which part of a payment, paid out by the gateway (never held by the app).
        Schema::create('payment_splits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->string('destination', 191); // the gateway's destination (sub-merchant) id, per gateway account and mode
            $table->unsignedBigInteger('amount'); // minor units
            $table->char('currency', 3);
            $table->unsignedBigInteger('refunded_amount')->default(0); // minor units, from succeeded refunds only
            $table->timestamps();

            $table->unique(['payment_id', 'destination']);
            $table->index('destination');
        });

        Schema::table('payment_refunds', function (Blueprint $table) {
            // How this refund is taken back from each destination: [{destination, amount}], minor units. Null: platform only.
            $table->json('splits')->nullable()->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->dropColumn('splits');
        });

        Schema::dropIfExists('payment_splits');
    }
};
