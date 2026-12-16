<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Saved cards (payments.saved-cards = on): the gateway's token and what the customer may see. Never a card number.
        Schema::create('payment_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete(); // the payment that saved it
            $table->string('driver', 30);
            $table->text('token');                        // encrypted at rest (model cast)
            $table->char('token_hash', 40);               // sha1 of the token: one row per card, no decryption to compare
            $table->string('customer_ref', 191)->nullable();
            $table->text('extra')->nullable();            // gateway ids needed to charge again (encrypted by the model)
            $table->string('brand', 30)->nullable();
            $table->char('last4', 4)->nullable();
            $table->unsignedTinyInteger('exp_month')->nullable();
            $table->unsignedSmallInteger('exp_year')->nullable();
            $table->timestamp('consented_at');            // when the customer agreed to be charged later
            $table->string('consent_version', 30);        // which wording they agreed to
            $table->timestamps();

            $table->unique(['user_id', 'driver', 'token_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_cards');
    }
};
