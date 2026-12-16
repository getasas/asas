<?php

declare(strict_types=1);

namespace Modules\Payments\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Http\Resources\PaymentResource;
use Modules\Payments\Models\Payment;

class PaymentController
{
    /** Filters: status, driver, user_id. Newest first. Permission is checked by rbac.auto. */
    public function index(Request $request): JsonResponse
    {
        $max     = (int) config('payments.max_per_page', 100);
        $perPage = max(1, min($max, (int) $request->query('per_page', (string) config('payments.per_page', 20))));

        $page = Payment::query()
            ->when(PaymentStatus::tryFrom((string) $request->query('status')), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('driver'), fn ($q, $driver) => $q->where('driver', (string) $driver))
            ->when($request->query('user_id'), fn ($q, $user) => $q->where('user_id', (int) $user))
            ->orderByDesc('id')
            ->paginate($perPage);

        return json([
            'items' => PaymentResource::collection($page->getCollection())->resolve($request),
            'meta'  => [
                'page'      => $page->currentPage(),
                'per_page'  => $page->perPage(),
                'total'     => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }
}
