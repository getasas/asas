<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->nullableMorphs('payable');
            $table->string('driver', 30);
            $table->string('reference', 120)->unique(); // our idempotency reference
            $table->string('gateway_reference', 191)->nullable(); // the gateway's id (invoice, charge, checkout, session)
            $table->unsignedBigInteger('amount'); // minor units
            $table->char('currency', 3);
            $table->string('status', 20)->default('pending');
            $table->text('redirect_url')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['driver', 'gateway_reference']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->string('driver', 30);
            $table->string('event_id', 191);
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->string('type', 100)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['driver', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
    }
};
