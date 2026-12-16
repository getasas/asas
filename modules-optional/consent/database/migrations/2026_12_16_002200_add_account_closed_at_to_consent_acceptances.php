<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consent_acceptances', function (Blueprint $table) {
            // When the account was deleted: the retention years count from here. Null while the account exists.
            // Records made before 0.2.0 are filled by the first consent:prune, the one place that reads users.
            $table->timestamp('account_closed_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('consent_acceptances', function (Blueprint $table) {
            $table->dropIndex(['account_closed_at']);
            $table->dropColumn('account_closed_at');
        });
    }
};
