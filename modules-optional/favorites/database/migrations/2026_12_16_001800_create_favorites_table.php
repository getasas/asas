<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('favoritable_type', 40); // the alias of a registered type, never a class name
            $table->unsignedBigInteger('favoritable_id');
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'favoritable_type', 'favoritable_id'], 'favorites_user_item_unique');
            $table->index(['user_id', 'created_at', 'id']);
            $table->index(['favoritable_type', 'favoritable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('favorites');
    }
};
