<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * users.token_version: a JWT signs in only while its `tv` claim equals it. Raised on a password change,
 * a block or ban and an email or phone change, which ends every token issued before.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'token_version')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedInteger('token_version')->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'token_version')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('token_version');
            });
        }
    }
};
