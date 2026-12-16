<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per number series; the issuing transaction locks the row, so a rollback gives the number back (gapless).
        Schema::create('commission_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('series', 40)->unique();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        // A closed period of one provider. Immutable: closing twice finds this row.
        Schema::create('commission_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('providers')->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end'); // the last day of the period, inclusive
            $table->char('currency', 3);
            $table->bigInteger('commission_minor')->default(0); // before VAT: sum of lines (refund lines are negative)
            $table->bigInteger('vat_minor')->default(0);
            $table->bigInteger('gross_minor')->default(0);
            $table->unsignedBigInteger('refund_debt_minor')->default(0); // information: what the provider came to owe in the period (taken from its next earnings)
            $table->timestamp('closed_at');
            $table->timestamps();

            $table->unique(['provider_id', 'period_start', 'period_end']);
        });

        // The tax invoice (positive lines) or the credit note (refund lines) of a statement. Immutable after issue.
        Schema::create('commission_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('statement_id')->constrained('commission_statements')->restrictOnDelete();
            $table->string('type', 20); // invoice | credit_note
            $table->string('series', 40);
            $table->unsignedInteger('sequence_no');
            $table->string('number', 60)->unique();
            $table->timestamp('issued_at');
            $table->char('currency', 3);
            $table->bigInteger('net_minor');
            $table->bigInteger('vat_minor');
            $table->bigInteger('gross_minor');
            $table->json('seller'); // snapshots at issue: a reprint never changes
            $table->json('buyer');
            $table->json('references')->nullable(); // a credit note: the invoice numbers it reverses
            $table->char('content_hash', 64);
            $table->json('authority')->nullable(); // what the ZATCA seam returned
            $table->timestamp('authority_submitted_at')->nullable();
            $table->timestamps();

            $table->unique(['statement_id', 'type']);
            $table->unique(['series', 'sequence_no']);
        });

        Schema::create('commission_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('statement_id')->constrained('commission_statements')->restrictOnDelete();
            $table->foreignId('document_id')->constrained('commission_documents')->restrictOnDelete();
            $table->unsignedBigInteger('ledger_entry_id')->unique(); // an entry is invoiced once
            $table->unsignedBigInteger('payment_id')->nullable()->index();
            $table->string('payable_type', 100)->nullable();
            $table->unsignedBigInteger('payable_id')->nullable();
            $table->string('description')->nullable();
            $table->timestamp('occurred_at');
            $table->bigInteger('net_minor');
            $table->bigInteger('vat_minor');
            $table->bigInteger('gross_minor');
            $table->string('vat_rate', 10)->nullable();
            $table->unsignedBigInteger('original_line_id')->nullable(); // a credit line: the invoice line it reverses
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_lines');
        Schema::dropIfExists('commission_documents');
        Schema::dropIfExists('commission_statements');
        Schema::dropIfExists('commission_sequences');
    }
};
