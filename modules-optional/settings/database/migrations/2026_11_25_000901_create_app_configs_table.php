<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * App configs table for server-driven dynamic configuration.
 *
 * Stores key-value pairs that the bootstrap endpoint delivers to clients.
 * Admin-editable without deployments (min version, UI config, limits, URLs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_configs', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('type', 20)->default('string');
            $table->text('value')->nullable();
            $table->string('group', 50);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('group');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_configs');
    }
};
