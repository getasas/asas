<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consent_documents', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            // Given at publish: 1, 2, 3... per kind. A draft has none.
            $table->unsignedInteger('number')->nullable();
            $table->boolean('requires_acceptance')->default(true);
            $table->json('title');
            $table->json('content');
            $table->char('content_hash', 64)->nullable();
            $table->timestamp('published_at')->nullable();
            // No key to users: the history stays when an admin account is removed.
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('published_by')->nullable();
            $table->timestamps();

            $table->unique(['kind', 'number']);
        });

        Schema::create('consent_acceptances', function (Blueprint $table) {
            $table->id();
            // No key to users: the record is evidence and survives the purge of a deleted account.
            $table->unsignedBigInteger('user_id');
            $table->foreignId('document_id')->constrained('consent_documents')->restrictOnDelete();
            $table->string('kind', 20);
            $table->unsignedInteger('number');
            $table->char('content_hash', 64);
            $table->string('locale', 10);
            $table->string('source', 20);
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('accepted_at');

            $table->unique(['user_id', 'document_id']);
            $table->index(['user_id', 'kind', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consent_acceptances');
        Schema::dropIfExists('consent_documents');
    }
};
