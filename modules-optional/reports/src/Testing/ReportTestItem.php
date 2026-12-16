<?php

declare(strict_types=1);

namespace Modules\Reports\Testing;

use App\Support\Testing\FixtureTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;

/** For tests only: an item that needs no other module (its table is made on first use). `hidden_at` is what hiding sets. */
final class ReportTestItem extends Model
{
    public $timestamps = false;

    protected $table = 'report_test_items';

    protected $guarded = ['*'];

    /** Call it at the start of a test, before anything is read (MySQL error 1412 otherwise). */
    public static function ensureTable(): void
    {
        FixtureTable::ensure('report_test_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('author_id');
            $table->string('body');
            $table->dateTime('hidden_at')->nullable();
            $table->boolean('is_public')->default(true);
        });
    }

    public static function make(int $authorId, string $body = 'text', bool $public = true): self
    {
        self::ensureTable();

        return self::query()->forceCreate(['author_id' => $authorId, 'body' => $body, 'is_public' => $public]);
    }
}
