<?php

declare(strict_types=1);

namespace Modules\Commission\Http\Controllers\Provider;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Commission\Models\CommissionDocument;
use Modules\Commission\Models\CommissionStatement;
use Modules\Commission\Support\Presenter;
use Modules\Providers\Models\Provider;

/** A provider reads its own statements and documents (ability earnings.view). Another provider's are 404. */
class CommissionController
{
    public function statements(Request $request, Provider $provider): JsonResponse
    {
        $page = CommissionStatement::query()->where('provider_id', $provider->getKey())->orderByDesc('period_end')->orderByDesc('id')
            ->paginate(max(1, min((int) config('commission.max_per_page', 100), (int) $request->query('per_page', (string) config('commission.per_page', 20)))));

        return json([
            'items' => $page->getCollection()->map(fn ($s) => Presenter::statement($s))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function statement(Provider $provider, int $statement): JsonResponse
    {
        $found = CommissionStatement::query()->where('provider_id', $provider->getKey())->with('documents.lines')->findOrFail($statement);

        return json(Presenter::statement($found, true));
    }

    public function document(Provider $provider, int $document): JsonResponse
    {
        return json(Presenter::document($this->find($provider, $document)->load('lines'), true));
    }

    public function print(Provider $provider, int $document): Response
    {
        return response(view('commission::document', ['document' => $this->find($provider, $document)->load('lines')])->render(), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function find(Provider $provider, int $id): CommissionDocument
    {
        return CommissionDocument::query()->whereIn('statement_id', CommissionStatement::query()->where('provider_id', $provider->getKey())->select('id'))->findOrFail($id);
    }
}
