<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('target_type', 40); // the alias of a registered target, never a class name
            $table->unsignedBigInteger('target_id');
            $table->foreignId('reported_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 40);
            $table->text('note')->nullable();
            $table->string('target_label', 190)->nullable(); // what the admin screen shows when the target is gone
            $table->json('snapshot')->nullable(); // the content as it was when reported (evidence), cleared with the reported user's account
            $table->string('status', 12)->default('open'); // open | dismissed | actioned
            // One open report per reporter and target: "reporter:type:id" while open, null once decided (unique ignores nulls).
            $table->string('open_key', 100)->nullable()->unique();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamp('content_hidden_at')->nullable(); // the target is hidden through this report's target
            $table->boolean('auto_hidden')->default(false);
            $table->timestamps();

            $table->index(['status', 'id']);
            $table->index(['target_type', 'target_id', 'status']);
            $table->index('reported_user_id');
            $table->index(['reporter_id', 'created_at']);
        });

        Schema::create('user_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['blocker_id', 'blocked_id']);
            $table->index('blocked_id');
        });

        // One row per block ever made, kept when it is lifted, so unblocking does not reset the daily limit on new blocks.
        Schema::create('user_block_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['blocker_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_block_log');
        Schema::dropIfExists('user_blocks');
        Schema::dropIfExists('content_reports');
    }
};
