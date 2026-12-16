<?php

declare(strict_types=1);

namespace Modules\Ledger\Testing;

use App\Support\Testing\FixtureTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;

/** For tests only: a saved ledger owner that needs no other module (its table is made on first use). */
final class TestOwner extends Model
{
    public $timestamps = false;

    protected $table = 'ledger_test_owners';

    protected $guarded = [];

    public static function make(int $id): self
    {
        FixtureTable::ensure('ledger_test_owners', fn (Blueprint $table) => $table->id());

        return self::query()->firstOrCreate(['id' => $id]);
    }
}
