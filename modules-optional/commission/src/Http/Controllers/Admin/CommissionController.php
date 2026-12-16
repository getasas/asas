<?php

declare(strict_types=1);

namespace Modules\Commission\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Commission\Models\CommissionDocument;
use Modules\Commission\Models\CommissionStatement;
use Modules\Commission\Services\Attribution;
use Modules\Commission\Services\CommissionCloser;
use Modules\Commission\Support\Presenter;

/** Platform staff (rbac.auto: the route name is the permission). */
class CommissionController
{
    /** Filters: provider_id, per_page. */
    public function statements(Request $request): JsonResponse
    {
        $request->validate(['provider_id' => ['sometimes', 'integer'], 'per_page' => ['sometimes', 'integer', 'min:1']], [], $this->names());

        $page = CommissionStatement::query()->when($request->filled('provider_id'), fn ($q) => $q->where('provider_id', $request->integer('provider_id')))
            ->orderByDesc('period_end')->orderByDesc('id')->paginate($this->perPage($request));

        return json(['items' => $page->getCollection()->map(fn ($s) => Presenter::statement($s))->all(), 'meta' => $this->meta($page)]);
    }

    public function statement(CommissionStatement $statement): JsonResponse
    {
        return json(Presenter::statement($statement->load('documents.lines'), true));
    }

    /** Filters: provider_id, type (invoice or credit_note), per_page. */
    public function documents(Request $request): JsonResponse
    {
        $request->validate(['provider_id' => ['sometimes', 'integer'], 'type' => ['sometimes', 'in:invoice,credit_note'], 'per_page' => ['sometimes', 'integer', 'min:1']], [], $this->names());

        $page = CommissionDocument::query()
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->query('type')))
            ->when($request->filled('provider_id'), fn ($q) => $q->whereIn('statement_id', CommissionStatement::query()->where('provider_id', $request->integer('provider_id'))->select('id')))
            ->orderByDesc('id')->paginate($this->perPage($request));

        return json(['items' => $page->getCollection()->map(fn ($d) => Presenter::document($d))->all(), 'meta' => $this->meta($page)]);
    }

    public function document(CommissionDocument $document): JsonResponse
    {
        return json(Presenter::document($document->load('lines'), true));
    }

    /** The printable tax invoice or credit note, from the stored snapshot (the browser prints or saves it as PDF). */
    public function print(CommissionDocument $document): Response
    {
        return response(view('commission::document', ['document' => $document->load('lines')])->render(), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /** Commission postings no statement holds yet, and why (no single provider can be named, or the refund's payment is not invoiced). */
    public function unattributed(Attribution $attribution, CommissionCloser $closer): JsonResponse
    {
        $items = [];

        foreach ($attribution->candidates()->limit(500)->get() as $row) {
            [$providerId, $reason, $paymentId] = $attribution->resolve($row);

            if ($providerId !== null) {
                continue;
            }

            $items[] = [
                'ledger_entry_id'  => (int) $row->id, 'payment_id' => $paymentId, 'reason' => $reason, 'kind' => $row->kind,
                'commission_minor' => (int) $row->commission, 'vat_minor' => (int) $row->vat, 'posted_at' => $row->created_at,
            ];
        }

        return json(['items' => $items]);
    }

    /** Closes the completed periods now (the scheduled command does the same every day). */
    public function close(Request $request, CommissionCloser $closer): JsonResponse
    {
        $request->validate(['provider_id' => ['sometimes', 'integer']], [], $this->names());

        $result = $closer->closeDue(null, $request->filled('provider_id') ? $request->integer('provider_id') : null);

        return json([
            'closed'       => array_map(fn ($s) => Presenter::statement($s), $result['statements']),
            'unattributed' => $result['unattributed'],
        ]);
    }

    private function perPage(Request $request): int
    {
        return max(1, min((int) config('commission.max_per_page', 100), (int) $request->query('per_page', (string) config('commission.per_page', 20))));
    }

    private function meta($page): array
    {
        return ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()];
    }

    /** @return array<string, string> Field names in validation messages. */
    private function names(): array
    {
        return [
            'provider_id' => __('Provider'),
            'type'        => __('Document type'),
            'per_page'    => __('Items per page'),
        ];
    }
}
