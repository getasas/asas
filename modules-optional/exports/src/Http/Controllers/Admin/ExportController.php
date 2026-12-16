<?php

declare(strict_types=1);

namespace Modules\Exports\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Exports\Contracts\ExportList;
use Modules\Exports\Exceptions\ExportException;
use Modules\Exports\Http\Requests\StartExportRequest;
use Modules\Exports\Http\Resources\ExportResource;
use Modules\Exports\Models\Export;
use Modules\Exports\Services\ExportService;

/** Platform staff (`rbac.auto`: the route name is the permission). An admin sees only the exports they asked for. */
class ExportController
{
    public function __construct(private readonly ExportService $exports) {}

    /** What this admin may export. */
    public function lists(Request $request): JsonResponse
    {
        return json([
            'items' => array_map(fn (ExportList $list) => [
                'key'     => $list->key(),
                'title'   => $list->title(),
                'filters' => array_keys($list->rules()),
                'formats' => ['xlsx', 'csv'],
            ], $this->exports->listsFor($request->user())),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1']]);

        $this->exports->failStuck((int) $request->user()->getKey());

        $page = Export::query()->where('user_id', $request->user()->getKey())->orderByDesc('id')
            ->paginate(max(1, min(100, (int) $request->query('per_page', '20'))));

        return json([
            'items' => ExportResource::collection($page->getCollection())->resolve($request),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, int $export): JsonResponse
    {
        return json((new ExportResource($this->own($request, $export)))->resolve($request));
    }

    public function store(StartExportRequest $request): JsonResponse
    {
        $data   = $request->validated();
        $export = $this->exports->start($request->user(), $data['list'], $data['format'] ?? 'xlsx', $data['filters'] ?? []);

        return json((new ExportResource($export))->resolve($request), __('The export started. You will find it in your exports.'), headerStatus: 201);
    }

    /** A download link that works without a login for a few minutes. */
    public function link(Request $request, int $export): JsonResponse
    {
        return json($this->exports->link($this->own($request, $export)));
    }

    private function own(Request $request, int $id): Export
    {
        return Export::query()->where('user_id', $request->user()->getKey())->find($id)
            ?? throw ExportException::notFound();
    }
}
