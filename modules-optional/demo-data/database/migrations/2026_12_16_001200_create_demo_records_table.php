<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per demo row in another table. The id is the order of creation: demo:purge deletes newest first.
        Schema::create('demo_records', function (Blueprint $table) {
            $table->id();
            $table->string('model_type', 191);            // morph alias (or class name when the model has none)
            $table->unsignedBigInteger('model_id');
            $table->string('link', 40);                   // the link that made it (providers, bookings, ...)
            $table->timestamp('created_at')->nullable();
            $table->unique(['model_type', 'model_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_records');
    }
};
