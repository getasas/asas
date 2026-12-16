<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Service\BaseCRUDService;
use App\Support\Testing\FixtureTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * The base CRUD list sorts only on fields the model whitelists, and toggle() flips only listed columns.
 */
final class CrudSortToggleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        FixtureTable::ensure('crud_sort_items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('secret');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_admin')->default(false);
            $table->timestamps();
        });

        // Inserted in this order; created_at makes "latest" the reverse of it.
        foreach ([['b', 'z', 1], ['c', 'x', 2], ['a', 'y', 3]] as [$name, $secret, $day]) {
            CrudSortItem::query()->forceCreate([
                'name'       => $name,
                'secret'     => $secret,
                'created_at' => now()->subDays(10 - $day),
                'updated_at' => now(),
            ]);
        }
    }

    public function test_sorts_on_a_whitelisted_field_both_ways(): void
    {
        $this->assertSame(['a', 'b', 'c'], $this->names(['sort' => ['name' => 'asc']]));
        $this->assertSame(['c', 'b', 'a'], $this->names(['sort' => ['name' => 'DESC']]));
        $this->assertSame(['a', 'b', 'c'], $this->names(['sort' => 'name', 'direction' => 'asc']));
    }

    public function test_an_unknown_or_unlisted_field_is_ignored_and_the_default_order_stays(): void
    {
        $latest = ['a', 'c', 'b'];

        $this->assertSame($latest, $this->names([]));
        $this->assertSame($latest, $this->names(['sort' => ['no_such_column' => 'asc']]));
        $this->assertSame($latest, $this->names(['sort' => 'no_such_column']));
        // In searchableFields but not in sortableFields: not sortable.
        $this->assertSame($latest, $this->names(['sort' => ['secret' => 'asc']]));
        $this->assertSame($latest, $this->names(['sort' => ['name; drop table users' => 'asc']]));
    }

    public function test_a_bad_direction_falls_back_to_ascending(): void
    {
        $this->assertSame(['a', 'b', 'c'], $this->names(['sort' => 'name', 'direction' => 'sideways']));
        $this->assertSame(['a', 'b', 'c'], $this->names(['sort' => ['name' => ['desc']]]));
    }

    public function test_without_sortable_fields_the_searchable_fields_are_the_whitelist(): void
    {
        $service = $this->service(new CrudSearchOnlyItem);

        $this->assertSame(['x', 'y', 'z'], $this->names(['sort' => ['secret' => 'asc']], $service, 'secret'));
        $this->assertSame(['a', 'c', 'b'], $this->names(['sort' => ['name' => 'asc']], $service));
    }

    public function test_malformed_sort_or_filters_input_does_not_break_the_list(): void
    {
        $this->assertSame(['a', 'c', 'b'], $this->names(['sort' => ['asc'], 'filters' => 'name']));
    }

    public function test_toggle_flips_a_listed_column(): void
    {
        $item = CrudSortItem::query()->where('name', 'a')->firstOrFail();

        $this->service()->toggle($item->id, 'is_active');

        $this->assertFalse((bool) $item->fresh()->is_active);
    }

    public function test_toggle_refuses_a_column_that_is_not_listed(): void
    {
        $item = CrudSortItem::query()->where('name', 'a')->firstOrFail();

        try {
            $this->service()->toggle($item->id, 'is_admin');
            $this->fail('toggle() flipped a column that is not in $toggleable.');
        } catch (InvalidArgumentException) {
            $this->assertFalse((bool) $item->fresh()->is_admin);
        }
    }

    private function service(?Model $model = null): BaseCRUDService
    {
        return new class($model ?? new CrudSortItem) extends BaseCRUDService
        {
            protected array $toggleable = ['is_active'];
        };
    }

    /**
     * @return list<string>
     */
    private function names(array $query, ?BaseCRUDService $service = null, string $column = 'name'): array
    {
        $request  = Request::create('/list', 'GET', $query + ['paginate' => '0']);
        $response = ($service ?? $this->service())->index($request, [], JsonResource::class);

        return array_column($response->getData(true)['data'], $column);
    }
}

final class CrudSortItem extends Model
{
    protected $table = 'crud_sort_items';

    protected $guarded = ['*'];

    public array $searchableFields = ['name', 'secret'];

    public array $sortableFields = ['name'];
}

final class CrudSearchOnlyItem extends Model
{
    protected $table = 'crud_sort_items';

    protected $guarded = ['*'];

    public array $searchableFields = ['secret'];
}
