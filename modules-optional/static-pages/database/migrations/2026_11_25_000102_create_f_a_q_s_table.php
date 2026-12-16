<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\StaticPages\Enums\FAQType;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('f_a_q_s', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->unsignedTinyInteger('type')->default(FAQType::GENERAL->value);
            $table->timestamps();
        });

        Schema::create('f_a_q_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('f_a_q_id')->constrained('f_a_q_s')->onDelete('cascade');
            $table->string('locale')->index();
            $table->string('question');
            $table->text('answer');
            $table->unique(['f_a_q_id', 'locale']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('f_a_q_translations');
        Schema::dropIfExists('f_a_q_s');
    }
};
