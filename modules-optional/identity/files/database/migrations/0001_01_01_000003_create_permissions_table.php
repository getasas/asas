<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the permissions table with resource-scoped columns.
 *
 * resource + action enable granular permission naming:
 * "orders.view", "orders.create", "users.delete"
 * Used by the RBAC engine for route-based auto-checking.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('route_name')->nullable();
            $table->string('resource', 50)->nullable();
            $table->string('action', 50)->nullable();
            $table->timestamps();

            $table->index(['resource', 'action']);
        });

        Schema::create('permission_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('permission_id')->constrained()->onDelete('cascade');
            $table->string('locale')->index();
            $table->string('title');
            $table->unique(['permission_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_translations');
        Schema::dropIfExists('permissions');
    }
};
