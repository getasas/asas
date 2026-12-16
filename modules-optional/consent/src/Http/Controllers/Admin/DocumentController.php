<?php

declare(strict_types=1);

namespace Modules\Consent\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Consent\Exceptions\ConsentException;
use Modules\Consent\Http\Requests\DocumentRequest;
use Modules\Consent\Http\Resources\AdminDocumentResource;
use Modules\Consent\Models\ConsentDocument;
use Modules\Consent\Services\ConsentService;

/** Platform staff (`rbac.auto`: the route name is the permission). Drafts are edited; publishing is final. */
class DocumentController
{
    public function __construct(private readonly ConsentService $service) {}

    /** Filters: kind, per_page. Newest first, drafts included. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'kind'     => ['sometimes', 'in:'.implode(',', ConsentDocument::KINDS)],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ], [], ['kind' => __('Document kind'), 'per_page' => __('Items per page')]);

        $page = ConsentDocument::query()
            ->when($request->query('kind'), fn ($q, $v) => $q->where('kind', $v))
            ->orderByDesc('id')
            ->paginate(max(1, min((int) config('consent.max_per_page'), (int) $request->query('per_page', (string) config('consent.per_page')))));

        return json([
            'items' => AdminDocumentResource::collection($page->getCollection())->resolve(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(int $document): JsonResponse
    {
        return $this->present($this->find($document));
    }

    public function store(DocumentRequest $request): JsonResponse
    {
        $document = ConsentDocument::query()->create($request->validated() + ['created_by' => auth('api')->id()]);

        return $this->present($document->refresh(), __('Draft saved.'), 201);
    }

    public function update(DocumentRequest $request, int $document): JsonResponse
    {
        $draft = $this->draft($document);
        $draft->update($request->validated());

        return $this->present($draft, __('Draft saved.'));
    }

    public function destroy(int $document): JsonResponse
    {
        $this->draft($document)->delete();

        return json(null, __('Draft deleted.'));
    }

    public function publish(int $document): JsonResponse
    {
        return $this->present($this->service->publish($this->find($document), auth('api')->id()), __('Version published.'));
    }

    private function present(ConsentDocument $document, string $message = '', int $status = 200): JsonResponse
    {
        return json((new AdminDocumentResource($document))->resolve(), $message, headerStatus: $status);
    }

    private function find(int $id): ConsentDocument
    {
        return ConsentDocument::query()->findOrFail($id);
    }

    private function draft(int $id): ConsentDocument
    {
        $document = $this->find($id);

        if ($document->isPublished()) {
            throw ConsentException::published();
        }

        return $document;
    }
}
