<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Controllers\Admin;

use App\Support\Money;
use App\Support\ProjectCurrency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Providers\Http\Requests\GatewayDestinationRequest;
use Modules\Providers\Http\Resources\ProviderResource;
use Modules\Providers\Models\Provider;
use Modules\Providers\Services\ProviderDebts;
use Modules\Providers\Services\ProviderMoney;
use Modules\Providers\Services\ProviderService;

/**
 * Platform staff (rbac.auto: the route name is the permission). Applications and profile or bank changes are
 * decided in the approvals inbox (admin.approvals.*), not here.
 */
class ProviderController
{
    public function __construct(private readonly ProviderService $providers, private readonly ProviderMoney $money, private readonly ProviderDebts $debts) {}

    /** Filters: status, q (name), per_page. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['sometimes', 'in:pending,active,suspended,closed'], 'q' => ['sometimes', 'string', 'max:100'], 'per_page' => ['sometimes', 'integer', 'min:1']]);

        $perPage = max(1, min((int) config('providers.max_per_page', 100), (int) $request->query('per_page', (string) config('providers.per_page', 20))));
        $page    = Provider::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name_ar', 'like', '%'.$request->query('q').'%')->orWhere('name_en', 'like', '%'.$request->query('q').'%')))
            ->orderByDesc('id')
            ->paginate($perPage);

        return json([
            'items' => $page->getCollection()->map(fn (Provider $p) => (new ProviderResource($p))->resolve($request))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, Provider $provider): JsonResponse
    {
        return json($this->detail($request, $provider));
    }

    /**
     * Providers that owe the platform (a chargeback, a refund share the platform bore), oldest debt first. A debt is
     * collected by hand (debtPaid, debtWriteOff); one open for providers.debt_alert_after_days notifies the holders of
     * this route's permission and the provider's owner.
     */
    public function debts(Request $request): JsonResponse
    {
        $rows = [];

        Provider::query()->orderBy('id')->chunkById(200, function ($providers) use (&$rows): void {
            foreach ($providers as $provider) {
                $owes = $this->money->owes($provider);

                if ($owes->isPositive()) {
                    $since   = $this->money->oldestOpenDebtAt($provider);
                    $overdue = $this->debts->overdue($provider);
                    $rows[]  = [
                        'provider_id' => $provider->id,
                        'name_ar'     => $provider->name_ar,
                        'name_en'     => $provider->name_en,
                        'currency'    => $owes->currency,
                        'owes'        => ['minor' => $owes->minor, 'amount' => $owes->toMajorString()],
                        'overdue'     => ['minor' => $overdue->minor, 'amount' => $overdue->toMajorString()],
                        'since'       => $since?->toIso8601String(),
                        'days_open'   => $since === null ? null : (int) $since->diffInDays(now()),
                    ];
                }
            }
        });

        usort($rows, fn (array $a, array $b) => strcmp((string) $a['since'], (string) $b['since']));

        return json($rows);
    }

    /** One provider's debt: open and overdue amounts, each open debit with its source, and what was paid or written off. */
    public function debt(Provider $provider): JsonResponse
    {
        return json($this->debts->detail($provider));
    }

    /** The provider paid (part of) its debt by bank transfer. Body: amount (minor units), reference (the transfer id), note. */
    public function debtPaid(Request $request, Provider $provider): JsonResponse
    {
        $data  = $request->validate(['amount' => ['required', 'integer', 'min:1'], 'reference' => ['required', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:255']]);
        $entry = $this->debts->close($provider, ProviderDebts::PAID, Money::ofMinor((int) $data['amount'], ProjectCurrency::code()), $data['reference'], $data['note'] ?? null, $request->user());

        return json(['ledger_entry_id' => $entry->getKey()] + $this->debts->detail($provider), __('The payment was recorded.'));
    }

    /** Any admin with this route's permission may write a debt off, with a reason (lead, 2026-12-13). Body: amount, reference, reason. */
    public function debtWriteOff(Request $request, Provider $provider): JsonResponse
    {
        $data  = $request->validate(['amount' => ['required', 'integer', 'min:1'], 'reference' => ['required', 'string', 'max:120'], 'reason' => ['required', 'string', 'max:255']]);
        $entry = $this->debts->close($provider, ProviderDebts::WRITE_OFF, Money::ofMinor((int) $data['amount'], ProjectCurrency::code()), $data['reference'], $data['reason'], $request->user());

        return json(['ledger_entry_id' => $entry->getKey()] + $this->debts->detail($provider), __('The debt was written off.'));
    }

    public function suspend(Request $request, Provider $provider): JsonResponse
    {
        return json($this->detail($request, $this->providers->suspend($provider)), __('The provider was suspended.'));
    }

    /** From suspended only: a pending provider becomes active when its application is approved. */
    public function activate(Request $request, Provider $provider): JsonResponse
    {
        return json($this->detail($request, $this->providers->reactivate($provider)), __('The provider is active again.'));
    }

    public function close(Request $request, Provider $provider): JsonResponse
    {
        return json($this->detail($request, $this->providers->close($provider)), __('The provider was closed.'));
    }

    /** Set after the provider is onboarded on the gateway. A provider cannot set it itself: it redirects money. */
    public function gateway(GatewayDestinationRequest $request, Provider $provider): JsonResponse
    {
        $this->providers->setGatewayDestination($provider, $request->validated('gateway_destination_id'));

        return json($this->detail($request, $provider->refresh()), __('Gateway destination saved.'));
    }

    /** @return array<string, mixed> */
    private function detail(Request $request, Provider $provider): array
    {
        $owes = $this->money->owes($provider);
        $bank = $provider->bankDetails();

        return (new ProviderResource($provider))->withWorkflow()->resolve($request) + [
            'gateway_destination_id' => $provider->gateway_destination_id,
            'bank_on_file'           => $bank !== null,
            'members'                => $provider->members()->count(),
            'owes'                   => ['minor' => $owes->minor, 'amount' => $owes->toMajorString(), 'currency' => $owes->currency],
        ];
    }
}
