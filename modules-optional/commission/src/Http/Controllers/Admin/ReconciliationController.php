<?php

declare(strict_types=1);

namespace Modules\Commission\Http\Controllers\Admin;

use App\Support\ProjectCurrency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Commission\Models\CommissionReconciliation;
use Modules\Commission\Models\CommissionReconciliationItem;
use Modules\Commission\Services\SettlementReconciler;
use Modules\Commission\Support\Presenter;

/** Gateway payout reports against the ledger (rbac.auto). Nothing here moves money. */
class ReconciliationController
{
    public function index(Request $request): JsonResponse
    {
        $page = CommissionReconciliation::query()->orderByDesc('id')->paginate(max(1, min((int) config('commission.max_per_page', 100), (int) $request->query('per_page', (string) config('commission.per_page', 20)))));

        return json([
            'items' => $page->getCollection()->map(fn ($r) => $this->run($r))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Filter: status (mismatch, matched, acknowledged) of the items. */
    public function show(Request $request, CommissionReconciliation $reconciliation): JsonResponse
    {
        $request->validate(['status' => ['sometimes', 'in:matched,mismatch,acknowledged']], [], $this->names());

        $items = $reconciliation->items()->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))->get();

        return json($this->run($reconciliation) + ['items' => $items->map(fn ($i) => $this->item($i))->all()]);
    }

    /** Body: from, to (dates, `to` exclusive), optional driver. 200 with `supported: false` when the driver cannot report. */
    public function store(Request $request, SettlementReconciler $reconciler): JsonResponse
    {
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after:from'], 'driver' => ['sometimes', 'string', 'max:30']], [], $this->names());

        $run = $reconciler->run(Carbon::parse($data['from']), Carbon::parse($data['to']), $data['driver'] ?? null, $request->user());

        if ($run === null) {
            return json(['supported' => false, 'message' => __('This payment gateway cannot report its settlements; nothing was compared.')]);
        }

        return json(['supported' => true] + $this->run($run) + ['items' => $run->items->map(fn ($i) => $this->item($i))->all()]);
    }

    /** Body: note (what was found). A reviewed difference stays on the record, marked acknowledged. */
    public function acknowledge(Request $request, CommissionReconciliationItem $item): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], [], $this->names());

        if ($item->status === CommissionReconciliationItem::MATCHED) {
            return json(null, __('Nothing to acknowledge: this line matched.'), 'error', 409);
        }

        $item->forceFill(['status' => CommissionReconciliationItem::ACKNOWLEDGED, 'note' => $data['note'], 'acknowledged_by' => $request->user()->getKey(), 'acknowledged_at' => now()])->save();

        return json($this->item($item));
    }

    /** @return array<string, string> Field names in validation messages. */
    private function names(): array
    {
        return [
            'status' => __('Status'),
            'from'   => __('From date'),
            'to'     => __('To date'),
            'driver' => __('Payment gateway'),
            'note'   => __('Note'),
        ];
    }

    private function run(CommissionReconciliation $r): array
    {
        return ['id' => $r->id, 'driver' => $r->driver, 'from' => $r->from_at->toIso8601String(), 'to' => $r->to_at->toIso8601String(), 'mismatches' => (int) $r->mismatches, 'created_at' => $r->created_at->toIso8601String()];
    }

    private function item(CommissionReconciliationItem $i): array
    {
        $currency = ProjectCurrency::code();

        return [
            'id'         => $i->id, 'reconciliation_id' => $i->reconciliation_id, 'destination' => $i->destination, 'provider_id' => $i->provider_id, 'status' => $i->status,
            'ledger'     => Presenter::money((int) $i->ledger_minor, $currency), 'reported' => Presenter::money((int) $i->reported_minor, $currency),
            'difference' => Presenter::money((int) $i->difference_minor, $currency), 'note' => $i->note, 'acknowledged_at' => $i->acknowledged_at?->toIso8601String(),
        ];
    }
}
