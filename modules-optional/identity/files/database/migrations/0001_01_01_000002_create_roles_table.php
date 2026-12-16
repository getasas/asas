<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the roles table with hierarchical RBAC support.
 *
 * parent_id enables role inheritance — child roles automatically
 * inherit all permissions from their parent. level tracks the
 * depth in the hierarchy for efficient traversal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->unsignedSmallInteger('level')->default(0);
            $table->string('slug')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('parent_id');
            $table->index('level');
        });

        Schema::create('role_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained()->onDelete('cascade');
            $table->string('locale')->index();
            $table->string('name');
            $table->unique(['role_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_translations');
        Schema::dropIfExists('roles');
    }
};
