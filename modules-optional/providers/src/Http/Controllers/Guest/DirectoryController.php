<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Controllers\Guest;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Providers\Http\Resources\PublicProviderResource;
use Modules\Providers\Models\Provider;

/** Public, no login: the active providers a customer can pick, with public data only. */
class DirectoryController
{
    /** GET ?q=&per_page=&page= : active providers by id, `q` matches the Arabic and English name. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q'        => ['sometimes', 'nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ], [], [
            'q'        => __('Search'),
            'per_page' => __('Items per page'),
        ]);

        $perPage = max(1, min((int) config('providers.max_per_page', 100), (int) ($data['per_page'] ?? config('providers.per_page', 20))));
        $term    = trim((string) ($data['q'] ?? ''));
        $like    = '%'.escape_like($term).'%';

        $page = Provider::query()->where('status', Provider::ACTIVE)
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw("name_ar like ? escape '!'", [$like])->orWhereRaw("name_en like ? escape '!'", [$like])))
            ->orderBy('id')
            ->paginate($perPage);

        return json([
            'items' => $page->getCollection()->map(fn (Provider $p) => (new PublicProviderResource($p))->resolve($request))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** One active provider; a pending, suspended, closed or unknown one is the same 404. */
    public function show(Request $request, int $provider): JsonResponse
    {
        $found = Provider::query()->where('status', Provider::ACTIVE)->findOrFail($provider);

        return json((new PublicProviderResource($found))->resolve($request));
    }
}
