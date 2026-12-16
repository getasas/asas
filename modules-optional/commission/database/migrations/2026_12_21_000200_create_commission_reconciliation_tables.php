<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One run: what the gateway reported as paid to each destination in a window, next to what the ledger says. No money moves.
        Schema::create('commission_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->string('driver', 30);
            $table->timestamp('from_at');
            $table->timestamp('to_at');
            $table->unsignedInteger('mismatches')->default(0);
            $table->foreignId('run_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('commission_reconciliation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reconciliation_id')->constrained('commission_reconciliations')->cascadeOnDelete();
            $table->string('destination', 191);
            $table->foreignId('provider_id')->nullable()->constrained('providers')->nullOnDelete();
            $table->char('currency', 3);
            $table->bigInteger('ledger_minor');   // earnings posted to the destination less refund debts, in the window
            $table->bigInteger('reported_minor'); // what the gateway says it paid
            $table->bigInteger('difference_minor'); // reported - ledger
            $table->string('status', 20);            // matched | mismatch | acknowledged
            $table->string('note', 500)->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->index(['reconciliation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_reconciliation_items');
        Schema::dropIfExists('commission_reconciliations');
    }
};
