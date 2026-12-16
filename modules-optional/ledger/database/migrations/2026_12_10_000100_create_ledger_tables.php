<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One account per owner, type and currency. The owner is any model (morph) or the platform (`platform`, 0).
        // balance_minor is the sum of the account's lines on its normal side, written only by post() under the
        // account's row lock (the overdraft check reads it from the locked row); ledger:verify checks it against the lines.
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 100);
            $table->unsignedBigInteger('owner_id');
            $table->string('type', 40);
            $table->char('currency', 3);
            $table->bigInteger('balance_minor')->default(0);
            $table->timestamps();

            $table->unique(['owner_type', 'owner_id', 'type', 'currency']);
        });

        // A journal entry: append-only. Corrections are reversal entries (reverses_entry_id, at most one each).
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key', 191)->unique();
            $table->char('fingerprint', 64); // hash of kind and lines: a replay with other content is refused
            $table->string('kind', 60);
            $table->string('description')->nullable();
            $table->foreignId('reverses_entry_id')->nullable()->unique()->constrained('ledger_entries')->restrictOnDelete();
            $table->string('rule', 40)->nullable();     // rounding rule used (Rounding::*)
            $table->string('vat_rate', 10)->nullable(); // VAT rate used, a decimal string
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // Lines of an entry: debit positive, credit negative; the lines of one entry sum to zero.
        Schema::create('ledger_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained('ledger_entries')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->bigInteger('amount');

            $table->index(['account_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_lines');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('ledger_accounts');
    }
};
