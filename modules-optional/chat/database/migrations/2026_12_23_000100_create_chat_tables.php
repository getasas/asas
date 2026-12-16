<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One thread per record. No foreign key to the record or to users: the record belongs to another module.
        Schema::create('chat_threads', function (Blueprint $table) {
            $table->id();
            $table->string('record_type', 60);          // morph alias, for example `booking`
            $table->unsignedBigInteger('record_id');
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->dateTime('last_message_at')->nullable();
            $table->timestamps();

            $table->unique(['record_type', 'record_id']);
            $table->index('last_message_at');
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();                                // ids grow in time order: they are the poll cursor
            $table->foreignId('thread_id')->constrained('chat_threads')->cascadeOnDelete();
            $table->unsignedBigInteger('sender_id')->nullable()->index();
            $table->string('sender_name', 150);          // kept on the message: it survives a removed member
            $table->string('sender_side', 20);           // customer | provider (whatever the record's module names)
            $table->text('body')->nullable();
            $table->dateTime('edited_at')->nullable();
            $table->dateTime('deleted_at')->nullable();  // deleted by the sender: the row stays, the client API shows nothing
            $table->dateTime('hidden_at')->nullable();   // hidden by an admin
            $table->unsignedBigInteger('hidden_by')->nullable();
            $table->string('hidden_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['thread_id', 'id']);
            $table->index(['thread_id', 'updated_at']);
        });

        // One pointer per person per thread: the last message they have read.
        Schema::create('chat_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('chat_threads')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('last_read_message_id')->default(0);
            $table->timestamps();

            $table->unique(['thread_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_reads');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_threads');
    }
};
