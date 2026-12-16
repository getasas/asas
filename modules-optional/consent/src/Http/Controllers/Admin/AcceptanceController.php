<?php

declare(strict_types=1);

namespace Modules\Consent\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Consent\Http\Resources\AcceptanceResource;
use Modules\Consent\Models\ConsentAcceptance;
use Modules\Consent\Models\ConsentDocument;

/** The evidence, read only. */
class AcceptanceController
{
    /** Filters: user_id, kind, document_id, per_page. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'user_id'     => ['sometimes', 'integer'],
            'kind'        => ['sometimes', 'in:'.implode(',', ConsentDocument::KINDS)],
            'document_id' => ['sometimes', 'integer'],
            'per_page'    => ['sometimes', 'integer', 'min:1'],
        ], [], [
            'user_id'     => __('User'),
            'kind'        => __('Document kind'),
            'document_id' => __('Document version'),
            'per_page'    => __('Items per page'),
        ]);

        $page = ConsentAcceptance::query()->with('user')
            ->when($request->query('user_id'), fn ($q, $v) => $q->where('user_id', $v))
            ->when($request->query('kind'), fn ($q, $v) => $q->where('kind', $v))
            ->when($request->query('document_id'), fn ($q, $v) => $q->where('document_id', $v))
            ->orderByDesc('id')
            ->paginate(max(1, min((int) config('consent.max_per_page'), (int) $request->query('per_page', (string) config('consent.per_page')))));

        return json([
            'items' => AcceptanceResource::collection($page->getCollection())->resolve(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }
}
