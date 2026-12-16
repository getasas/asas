<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phone values that appear on more than one user.
     */
    public static function duplicatePhones(): \Illuminate\Support\Collection
    {
        return DB::table('users')
            ->whereNotNull('phone')
            ->select('phone')
            ->groupBy('phone')
            ->havingRaw('count(*) > 1')
            ->pluck('phone');
    }

    public function up(): void
    {
        $duplicates = static::duplicatePhones();

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                "users.phone cannot become unique: {$duplicates->count()} phone value(s) belong to more than one user. "
                .'Resolve them by hand (nothing was changed), then run the migration again.'
            );
        }

        Schema::table('users', fn ($table) => $table->unique('phone'));
    }

    public function down(): void
    {
        Schema::table('users', fn ($table) => $table->dropUnique(['phone']));
    }
};
