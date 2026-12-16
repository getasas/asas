<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a one-time code is for: `login` (sign-in by code, client and extra app types) or `admin-login`. A row with no
 * purpose is a sign-up, a password reset or a contact change, and it can never complete a sign-in. Old rows keep
 * the empty value, so they stay what they were. Written and checked by the Verification service.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('verifications', 'purpose')) {
            Schema::table('verifications', function (Blueprint $table) {
                $table->string('purpose', 30)->nullable()->after('phone_code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('verifications', 'purpose')) {
            Schema::table('verifications', function (Blueprint $table) {
                $table->dropColumn('purpose');
            });
        }
    }
};
