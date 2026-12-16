<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sliders 0.3: dates, audience, placement, target, provider banners, and the `slider` morph alias. */
return new class extends Migration
{
    private const OLD_TYPE = 'Modules\\Sliders\\Models\\Slider';

    public function up(): void
    {
        Schema::table('sliders', function (Blueprint $table) {
            $table->string('placement', 50)->default('home');
            $table->string('audience', 10)->default('all');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->string('target_type', 50)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->unsignedBigInteger('provider_id')->nullable()->index(); // no key: providers is optional
            $table->string('status', 20)->default('active');
            $table->string('reject_reason', 1000)->nullable();
        });

        $this->rewriteMorphType(self::OLD_TYPE, 'slider');
    }

    public function down(): void
    {
        $this->rewriteMorphType('slider', self::OLD_TYPE);

        Schema::table('sliders', function (Blueprint $table) {
            $table->dropIndex(['provider_id']);
            $table->dropColumn(['placement', 'audience', 'starts_at', 'ends_at', 'target_type', 'target_id', 'provider_id', 'status', 'reject_reason']);
        });
    }

    /** Slides saved by 0.2 keep their image: the media rows stored the class name, 0.3 stores the alias. */
    public function rewriteMorphType(string $from, string $to): void
    {
        if (Schema::hasTable('media')) {
            DB::table('media')->where('model_type', $from)->update(['model_type' => $to]);
        }
    }
};
