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
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('admin_notification_id')->nullable()->constrained('admin_notifications')->nullOnDelete();
            $table->morphs('notifiable');
            $table->string('type');                 // Laravel Notification class (e.g., App\Notifications\YourNotificationClass)
            $table->text('data')->nullable();       // Optional: Custom data for this user, if needed
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
