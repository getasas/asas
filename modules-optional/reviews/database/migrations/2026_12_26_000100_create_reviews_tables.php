<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The criteria of multi mode (admin-managed). A criterion is deactivated, never deleted: history and averages stay.
        Schema::create('review_criteria', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name_ar');
            $table->string('name_en')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->string('reviewable_type', 40);              // morph alias of the reviewed model (provider)
            $table->unsignedBigInteger('reviewable_id');
            $table->string('source_type', 40)->nullable();      // morph alias of what makes the review possible (booking)
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->decimal('overall', 3, 2);                   // the stars, or the average of the criterion stars
            $table->text('comment')->nullable();
            $table->string('status', 10);                       // published | pending | hidden
            $table->text('hidden_reason')->nullable();
            $table->dateTime('published_at')->nullable();       // set the first time it is published
            // One review per source (or per author and target without a source). A unique index over nullable columns
            // does not work in MySQL, so the rule is one string: source:<alias>:<id>:<alias>:<id> or author:<id>:<alias>:<id>.
            $table->string('dedupe_key', 150)->unique();
            $table->text('reply')->nullable();
            $table->dateTime('replied_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['reviewable_type', 'reviewable_id', 'status', 'id'], 'reviews_target_index');
            $table->index('author_id');
        });

        Schema::create('review_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained('reviews')->cascadeOnDelete();
            $table->foreignId('criterion_id')->constrained('review_criteria')->restrictOnDelete();
            $table->unsignedTinyInteger('stars');

            $table->unique(['review_id', 'criterion_id']);
        });

        // Stored averages of the published reviews. criterion_id 0 is the overall (never NULL: a unique index treats NULLs as distinct).
        Schema::create('review_aggregates', function (Blueprint $table) {
            $table->id();
            $table->string('reviewable_type', 40);
            $table->unsignedBigInteger('reviewable_id');
            $table->unsignedBigInteger('criterion_id')->default(0);
            $table->unsignedInteger('reviews_count')->default(0);
            $table->decimal('stars_sum', 14, 2)->default(0);
            $table->decimal('average', 3, 2)->nullable();
            $table->timestamps();

            $table->unique(['reviewable_type', 'reviewable_id', 'criterion_id'], 'review_aggregates_target_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_aggregates');
        Schema::dropIfExists('review_scores');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('review_criteria');
    }
};
