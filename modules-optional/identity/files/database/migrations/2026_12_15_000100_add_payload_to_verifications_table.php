<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sign-up keeps what it asks for: the name and the password HASH wait on the verification row
 * (same token, same expiry) until the code is confirmed. Written and read by identity only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('verifications', 'payload')) {
            Schema::table('verifications', function (Blueprint $table) {
                $table->json('payload')->nullable()->after('phone_code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('verifications', 'payload')) {
            Schema::table('verifications', function (Blueprint $table) {
                $table->dropColumn('payload');
            });
        }
    }
};
