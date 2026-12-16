<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_ticket_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 120);
            $table->string('name_ar', 120);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // No foreign keys to users or to the related record: they belong to other modules. Account deletion cleans up.
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->foreignId('category_id')->constrained('support_ticket_categories');
            $table->string('subject', 200);
            $table->string('status', 20);                  // open | answered | closed
            $table->string('priority', 10);                // low | normal | high, set by staff
            $table->unsignedBigInteger('assignee_id')->nullable()->index();
            $table->string('record_type', 60)->nullable(); // alias of a registered ticket subject, for example `booking`
            $table->unsignedBigInteger('record_id')->nullable();
            $table->string('client_token', 64)->nullable();
            $table->dateTime('last_message_at');
            $table->dateTime('last_staff_reply_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->string('closed_by', 10)->nullable();   // user | staff | auto
            $table->timestamps();

            $table->unique(['user_id', 'client_token']);
            $table->index(['user_id', 'last_message_at']);
            $table->index(['status', 'last_message_at']);
            $table->index(['record_type', 'record_id']);
        });

        Schema::create('support_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->unsignedBigInteger('author_id')->nullable()->index();
            $table->boolean('is_staff')->default(false);
            $table->text('body')->nullable();
            $table->string('client_token', 64)->nullable();
            $table->timestamps();

            $table->unique(['ticket_id', 'author_id', 'client_token']);
            $table->index(['ticket_id', 'id']);
        });

        // Staff only. A table of its own, so no client query can ever return a note.
        Schema::create('support_ticket_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->unsignedBigInteger('author_id')->nullable()->index();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_notes');
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('support_ticket_categories');
    }
};
