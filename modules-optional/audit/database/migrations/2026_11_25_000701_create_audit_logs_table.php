<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the audit_logs table for tracking model changes and admin actions.
 *
 * Stores old/new values as JSON diffs, the actor who made the change,
 * and request metadata (IP, user agent, correlation ID) for full traceability.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('auditable_type');
            $table->unsignedBigInteger('auditable_id');
            $table->enum('action', ['created', 'updated', 'deleted', 'admin_action']);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            # ── Indexes for common query patterns ─────────────────────────────
            $table->index(['auditable_type', 'auditable_id'], 'idx_auditable');
            $table->index('actor_id', 'idx_actor');
            $table->index('created_at', 'idx_created');
            $table->index('action', 'idx_action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
