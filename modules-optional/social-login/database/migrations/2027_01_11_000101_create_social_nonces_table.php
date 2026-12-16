<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nonces this server issued and tokens already used. In the database, not the cache: a `cache:clear` on a
 * deploy must not make a used token usable again, and every server of the project sees the same rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_nonces', function (Blueprint $table) {
            $table->id();
            $table->string('hash', 64)->unique();
            $table->string('purpose', 10);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_nonces');
    }
};
