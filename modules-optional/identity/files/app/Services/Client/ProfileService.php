<?php

declare(strict_types=1);

namespace App\Services\Client;

use App\Http\Resources\Shared\ProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileService
{
    public function __construct(private readonly AccountDeletionService $deletion) {}

    public function show(): JsonResponse
    {
        $user = auth('api')->user();

        return json(ProfileResource::make($user), __('Profile retrieved successfully'));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->update($request->validated());

        return json(ProfileResource::make($user->fresh()), __('Profile updated successfully'));
    }

    public function deleteAccount(Request $request): JsonResponse
    {
        $this->deletion->erase($request->user());

        # The deletion already made every token useless; this also blacklists the one used now.
        try {
            auth('api')->logout();
        } catch (\Throwable) {
        }

        return json(null, __('Account deleted successfully'));
    }
}
