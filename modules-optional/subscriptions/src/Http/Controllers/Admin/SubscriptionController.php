<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Services\SubscriptionFlow;
use Modules\Subscriptions\Support\FieldNames;
use Modules\Subscriptions\Support\Present;

/** Platform staff (`rbac.auto`: the route name is the permission). */
class SubscriptionController
{
    public function __construct(private readonly SubscriptionFlow $flow) {}

    /** Filters: status, plan_id, subscriber_type, subscriber_id, per_page. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status'          => ['sometimes', 'in:'.implode(',', array_column(SubscriptionStatus::cases(), 'value'))],
            'plan_id'         => ['sometimes', 'integer'],
            'subscriber_type' => ['sometimes', 'string', 'max:40'],
            'subscriber_id'   => ['sometimes', 'integer'],
            'per_page'        => ['sometimes', 'integer', 'min:1'],
        ], [], FieldNames::all());

        $page = Subscription::query()->with('plan')
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('plan_id'), fn ($q, $v) => $q->where('plan_id', $v))
            ->when($request->query('subscriber_type'), fn ($q, $v) => $q->where('subscriber_type', $v))
            ->when($request->query('subscriber_id'), fn ($q, $v) => $q->where('subscriber_id', $v))
            ->orderByDesc('id')
            ->paginate(max(1, min((int) config('subscriptions.max_per_page', 100), (int) $request->query('per_page', (string) config('subscriptions.per_page', 20)))));

        return json([
            'items' => $page->getCollection()->map(fn (Subscription $s) => Present::subscription($s, true))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(int $subscription): JsonResponse
    {
        return json(Present::subscription(Subscription::query()->with('plan')->findOrFail($subscription), true));
    }

    /** Stops renewal; the subscriber keeps the plan to the end of the paid period. */
    public function cancel(int $subscription): JsonResponse
    {
        $model = $this->flow->cancel(Subscription::query()->findOrFail($subscription));

        return json(Present::subscription($model->load('plan'), true), __('Subscription cancelled.'));
    }
}
