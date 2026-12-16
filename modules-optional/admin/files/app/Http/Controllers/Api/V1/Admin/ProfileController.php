<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Profile\ChangePasswordRequest;
use App\Http\Requests\Admin\Profile\UpdateProfileRequest;
use App\Http\Resources\Shared\ProfileResource;
use App\Services\Admin\Commands\ProfileCommandService;
use Illuminate\Http\JsonResponse;

/**
 * Admin profile management — thin delegation layer.
 */
class ProfileController extends Controller
{
    # ── Constructor ───────────────────────────────────────────────────────────

    public function __construct(
        private readonly ProfileCommandService $commands,
    ) {}

    # ── Endpoints ─────────────────────────────────────────────────────────────

    public function show(): JsonResponse
    {
        $user = auth('api')->user();

        return json(ProfileResource::make($user), __('Profile retrieved successfully'));
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        return $this->commands->update($request->validated());
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        return $this->commands->changePassword($request->validated());
    }
}
