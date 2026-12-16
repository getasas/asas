<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\User\UserDetailsResource;
use App\Http\Resources\Admin\User\UserResource;
use App\Services\Admin\UserService;
use App\Support\Modules\UserRelations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin user management — thin delegation.
 */
class UserController extends Controller
{
    public function __construct(
        private readonly UserService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->service->index($request, ['role'], UserResource::class);
    }

    public function show(int $id): JsonResponse
    {
        # addresses and wallet exist only when their layer or module is installed.
        $load = ['role', ...array_filter(['addresses', 'wallet'], UserRelations::has(...))];

        return $this->service->show($id, $load, UserDetailsResource::class);
    }

    public function toggleActive(int $id): JsonResponse
    {
        return $this->service->toggleActive($id);
    }
}
