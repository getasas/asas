<?php

declare(strict_types=1);

namespace Modules\Approvals\Testing;

use App\Support\Testing\FixtureTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Modules\Approvals\Concerns\RequiresApproval;
use Modules\Approvals\Contracts\Approvable;

/**
 * For tests only: an approvable record that needs no other module (its table is made on first use).
 * A race-test worker is a separate process, so it calls register() to learn the morph alias.
 */
final class TestItem extends Model implements Approvable
{
    use RequiresApproval;

    public $timestamps = false;

    protected $table = 'approval_test_items';

    protected $guarded = ['*'];

    public static function register(): void
    {
        Relation::morphMap(['approval_test_item' => self::class]);
    }

    public static function make(string $name = 'Old name', int $price = 100): self
    {
        FixtureTable::ensure('approval_test_items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('price');
            $table->string('secret')->nullable();
        });

        self::register();

        return self::query()->forceCreate(['name' => $name, 'price' => $price]);
    }

    public function approvableFields(): array
    {
        return ['name', 'price'];
    }
}
