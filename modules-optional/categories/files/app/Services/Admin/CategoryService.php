<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Core\Service\BaseCRUDService;
use App\Core\Traits\SyncsTranslations;
use App\Exceptions\CategoryException;
use App\Models\Category;
use App\Support\Categories\CategoryKinds;
use App\Support\Categories\CategoryUsage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Category CRUD service with translation sync, kinds (lists), order and the "in use" check on delete.
 *
 * @package App\Services\Admin
 */
class CategoryService extends BaseCRUDService
{
    use SyncsTranslations {
        beforeSave as private translationsBeforeSave;
    }

    public function __construct()
    {
        parent::__construct(new Category);
    }

    /** A new item takes its parent's kind (or `general`) and goes last; the kind of an item never changes. */
    public function beforeSave(Request $request, Model $model): mixed
    {
        $data = $this->translationsBeforeSave($request, $model);

        if ($model->exists) {
            unset($data['kind']);

            return $data;
        }

        $parent = isset($data['parent_id']) ? Category::query()->find($data['parent_id']) : null;
        $kind   = $data['kind'] ?? $parent?->kind ?? CategoryKinds::DEFAULT;

        $data['kind'] = $kind;

        if (! isset($data['sort_order'])) {
            $data['sort_order'] = 1 + (int) Category::query()->where('kind', $kind)->where('parent_id', $parent?->getKey())->max('sort_order');
        }

        return $data;
    }

    /** The check and the delete run in one transaction, on a locked row. */
    public function destroy(int|string $id): JsonResponse
    {
        return DB::transaction(fn (): JsonResponse => parent::destroy($id));
    }

    public function beforeDestroy(Model $model): void
    {
        $item = Category::query()->whereKey($model->getKey())->lockForUpdate()->firstOrFail();

        if ($item->children()->exists()) {
            throw CategoryException::hasChildren();
        }

        if (CategoryUsage::isUsed($item)) {
            throw CategoryException::inUse();
        }

        if (config('categories.delete_unregistered') === 'refuse' && ! CategoryUsage::isCovered($item->kind)) {
            throw CategoryException::unregistered();
        }
    }

    /**
     * Puts the given items in the given order (1, 2, 3 ...). They are siblings: one kind, one parent.
     *
     * @param  list<int>  $ids
     */
    public function reorder(array $ids): void
    {
        DB::transaction(function () use ($ids): void {
            foreach ($ids as $position => $id) {
                Category::query()->whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });
    }

    /** @return list<array{kind: string, items: int, declared: bool}> the declared kinds, then any kind that has rows but is not declared any more */
    public function kinds(): array
    {
        $counts = Category::query()->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind');
        $kinds  = array_values(array_unique([...CategoryKinds::all(), ...$counts->keys()->all()]));

        return array_map(fn (string $kind): array => [
            'kind'     => $kind,
            'items'    => (int) ($counts[$kind] ?? 0),
            'declared' => CategoryKinds::has($kind),
        ], $kinds);
    }
}
