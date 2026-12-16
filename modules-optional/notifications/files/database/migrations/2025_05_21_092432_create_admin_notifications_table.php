<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('admin_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();

            if (Schema::hasTable('users')) {
                $table->foreign('admin_id')->references('id')->on('users')->nullOnDelete();
            }

            $table->string('type');                     // Type of target users: supervisor, etc.
            $table->json('content');
            $table->json('receivers_data')->nullable(); // Optional: Additional data for targeting specific users or groups
            $table->boolean('is_sent')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_notifications');
    }
};
