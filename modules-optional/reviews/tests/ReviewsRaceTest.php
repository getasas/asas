<?php

declare(strict_types=1);

namespace Modules\Reviews\Tests;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewAggregate;
use Modules\Reviews\Models\ReviewCriterion;
use Modules\Reviews\Services\ReviewService;
use Modules\Reviews\Testing\ReviewsHelpers;
use Tests\TestCase;

/**
 * Real concurrency, MySQL only. Several processes write reviews of the same target at once (create, hide, edit,
 * delete): the stored count, sum and average always equal what the published rows say. On sqlite this is SKIPPED, and
 * a skip is not a pass: run it before trusting the module with
 * `php artisan test -c phpunit.mysql.xml --filter=ReviewsRace` against an EMPTY test database (it truncates).
 */
final class ReviewsRaceTest extends TestCase
{
    use DatabaseTruncation, ReviewsHelpers;

    protected function setUp(): void
    {
        // Skip BEFORE the framework boots the database (docs/MODULE-CONVENTIONS.md section 5): a late skip leaves the in-memory database migrated-but-empty for the next tests.
        if ((getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? null)) === 'sqlite') {
            $this->markTestSkipped('needs MySQL: sqlite in memory cannot prove row locks or parallel writes');
        }

        parent::setUp();
        $this->requiresAdmin();
        $this->seed();
        config(['reviews.criteria' => 'multi', 'reviews.moderation' => 'publish', 'reviews.window_days' => '30', 'reviews.edit_hours' => '48', 'reviews.direct_types' => ['user']]);
    }

    protected function tearDown(): void
    {
        if (! isset($this->app)) {
            return; // skipped before the app booted
        }

        if (DB::connection()->getDriverName() !== 'sqlite') {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            $tables = DB::table('information_schema.tables')->where('table_schema', DB::getDatabaseName())->where('table_type', 'BASE TABLE')->select('table_name as name')->pluck('name');

            foreach ($tables as $table) {
                if ($table !== 'migrations') {
                    DB::table($table)->truncate();
                }
            }

            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        parent::tearDown();
    }

    /** @param  list<string>  $codes */
    private function race(array $codes): array
    {
        $barrier = storage_path('framework/testing/reviews-race-'.uniqid().'.go');
        @mkdir(dirname($barrier), 0777, true);

        $procs = [];
        $pipes = [];

        foreach ($codes as $i => $code) {
            $script = sprintf(
                'chdir(%s); require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); '
                .'$deadline = microtime(true) + 20; while (! is_file(%s) && microtime(true) < $deadline) { usleep(2000); } '
                .'try { %s } catch (Throwable $e) { echo "ERR ".get_class($e).": ".$e->getMessage(); }',
                var_export(base_path(), true), var_export($barrier, true), 'config(["reviews.criteria" => "multi", "reviews.moderation" => "publish", "reviews.edit_hours" => "48", "reviews.direct_types" => ["user"]]); '.$code,
            );
            $procs[$i] = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
        }

        usleep(1_500_000);
        touch($barrier);

        $results = [];

        foreach ($procs as $i => $proc) {
            $results[] = stream_get_contents($pipes[$i][1]).stream_get_contents($pipes[$i][2]);
            proc_close($proc);
        }

        @unlink($barrier);

        return $results;
    }

    /** Every figure in the aggregate rows equals a fresh count of the published rows. */
    private function assertAggregatesTrue(int $target): void
    {
        $published = Review::query()->where(['reviewable_type' => 'user', 'reviewable_id' => $target, 'status' => 'published'])->get();
        $overall   = ReviewAggregate::query()->where(['reviewable_type' => 'user', 'reviewable_id' => $target, 'criterion_id' => 0])->firstOrFail();

        $this->assertSame($published->count(), (int) $overall->reviews_count);
        $this->assertEqualsWithDelta((float) $published->sum('overall'), (float) $overall->stars_sum, 0.001);
        $this->assertSame($published->count() ? number_format($published->sum('overall') / $published->count(), 2, '.', '') : null, $overall->average);

        foreach (ReviewCriterion::query()->get() as $criterion) {
            $stars = DB::table('review_scores as s')->join('reviews as r', 'r.id', '=', 's.review_id')->where('r.reviewable_id', $target)->where('r.status', 'published')->whereNull('r.deleted_at')->where('s.criterion_id', $criterion->id);
            $row   = ReviewAggregate::query()->where(['reviewable_id' => $target, 'criterion_id' => $criterion->id])->firstOrFail();

            $this->assertSame((int) (clone $stars)->count(), (int) $row->reviews_count, "criterion {$criterion->key} count");
            $this->assertEqualsWithDelta((float) (clone $stars)->sum('s.stars'), (float) $row->stars_sum, 0.001, "criterion {$criterion->key} sum");
        }
    }

    public function test_many_reviews_written_at_once_leave_the_averages_true(): void
    {
        $this->criterion('quality', 1);
        $this->criterion('time', 2);
        $target = $this->client();
        $codes  = [];

        foreach (range(1, 10) as $i) {
            $author  = $this->client();
            $codes[] = sprintf(
                '$u = App\Models\User::query()->findOrFail(%d); echo get_class(app(Modules\Reviews\Services\ReviewService::class)->create($u, ["reviewable_type" => "user", "reviewable_id" => %d, "scores" => ["quality" => %d, "time" => %d]])) === Modules\Reviews\Models\Review::class ? "ok" : "no";',
                $author->id, $target->id, ($i % 5) + 1, (($i + 2) % 5) + 1,
            );
        }

        $outputs = $this->race($codes);

        $this->assertSame(array_fill(0, 10, 'ok'), $outputs, implode("\n", $outputs));
        $this->assertSame(10, Review::query()->count());
        $this->assertAggregatesTrue($target->id);
    }

    public function test_a_mix_of_hide_edit_and_delete_at_once_leaves_the_averages_true(): void
    {
        $this->criterion('quality', 1);
        $target  = $this->client();
        $service = app(ReviewService::class);
        $reviews = [];

        foreach (range(1, 9) as $i) {
            $author    = $this->client();
            $reviews[] = [$service->create($author, ['reviewable_type' => 'user', 'reviewable_id' => $target->id, 'scores' => ['quality' => ($i % 5) + 1]]), $author];
        }

        $codes = [];

        foreach ($reviews as $i => [$review, $author]) {
            $codes[] = match ($i % 3) {
                0       => sprintf('app(Modules\Reviews\Services\ReviewService::class)->hide(Modules\Reviews\Models\Review::query()->findOrFail(%d), "x"); echo "ok";', $review->id),
                1       => sprintf('app(Modules\Reviews\Services\ReviewService::class)->update(Modules\Reviews\Models\Review::query()->findOrFail(%d), ["scores" => ["quality" => 5]]); echo "ok";', $review->id),
                default => sprintf('app(Modules\Reviews\Services\ReviewService::class)->delete(Modules\Reviews\Models\Review::query()->findOrFail(%d)); echo "ok";', $review->id),
            };
        }

        $outputs = $this->race($codes);

        $this->assertSame(array_fill(0, 9, 'ok'), $outputs, implode("\n", $outputs));
        $this->assertAggregatesTrue($target->id);
    }

    public function test_two_writers_for_one_unique_review_get_one_review_and_a_clean_refusal(): void
    {
        $this->criterion('quality', 1);
        $target = $this->client();
        $author = $this->client();
        $code   = sprintf(
            '$u = App\Models\User::query()->findOrFail(%d); try { app(Modules\Reviews\Services\ReviewService::class)->create($u, ["reviewable_type" => "user", "reviewable_id" => %d, "scores" => ["quality" => 4]]); echo "ok"; } catch (Modules\Reviews\Exceptions\ReviewException $e) { echo $e->errorCode; }',
            $author->id, $target->id,
        );

        $outputs = $this->race([$code, $code, $code, $code]);

        $this->assertSame(1, count(array_filter($outputs, fn ($o) => $o === 'ok')), implode(', ', $outputs));
        $this->assertSame(3, count(array_filter($outputs, fn ($o) => $o === 'REVIEW_ALREADY_EXISTS')), implode(', ', $outputs));
        $this->assertSame(1, Review::query()->count());
        $this->assertAggregatesTrue($target->id);
    }
}
