<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per provider identity linked to a user.
 *
 * Keyed on the provider's `sub` (`subject`), never on the email: an email can change at the provider.
 * `refresh_token` and `client_id` are Apple only: what account deletion and unlink hand back to Apple.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('subject');
            $table->string('email')->nullable();
            $table->string('client_id')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'subject']);
            # A user links each provider at most once.
            $table->unique(['user_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
