<?php

declare(strict_types=1);

namespace App\Services\Admin\Queries;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationQueryService
{
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) ($request->get('per_page') ?? 15), 100));

        $result = DatabaseNotification::query()->latest()->paginate($perPage);

        return json($result, __('Notifications retrieved successfully'));
    }
}
