<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->string('approvable_type', 100);
            $table->unsignedBigInteger('approvable_id');
            $table->json('proposed');   // field => new value
            $table->json('original');   // field => live value when submitted (to detect a stale request)
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            // "type|id" while pending, null after: a portable "one pending request per record" unique index.
            $table->string('pending_key', 160)->nullable()->unique();
            $table->text('reason')->nullable();          // why it was rejected
            $table->json('rejected_fields')->nullable(); // which proposed fields the reviewer objects to
            $table->string('submitted_by_type', 100)->nullable();
            $table->unsignedBigInteger('submitted_by_id')->nullable();
            $table->string('decided_by_type', 100)->nullable();
            $table->unsignedBigInteger('decided_by_id')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['approvable_type', 'approvable_id']);
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};
