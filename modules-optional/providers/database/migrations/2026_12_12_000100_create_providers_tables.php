<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('providers', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar');
            $table->string('name_en')->nullable();
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('contact_email')->nullable();
            $table->string('commercial_registration', 50)->nullable();
            $table->string('tax_number', 50)->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending | active | suspended | closed
            $table->text('bank_details')->nullable();                  // encrypted (payout and bank details)
            $table->string('gateway_destination_id', 191)->nullable()->index(); // the gateway's id for split payouts
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('debt_alerted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('provider_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('providers')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 20); // owner | manager | staff
            $table->timestamps();

            $table->unique(['provider_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('provider_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('providers')->cascadeOnDelete();
            $table->string('role', 20);                          // manager | staff
            $table->string('phone', 30)->nullable()->index();    // digits, as identity stores them
            $table->string('email')->nullable()->index();        // lower case
            $table->char('token_hash', 64)->unique();            // SHA-256 of the token; the token itself is never stored
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['provider_id', 'accepted_at', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_invites');
        Schema::dropIfExists('provider_members');
        Schema::dropIfExists('providers');
    }
};
