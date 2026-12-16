<?php

declare(strict_types=1);

namespace Modules\Settings\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shared\ProfileResource;
use Illuminate\Http\JsonResponse;
use Modules\Settings\Http\Requests\Client\UpdateSettingRequest;

/**
 * Client settings (locale + notifications toggle).
 *
 * @package Modules\Settings\Http\Controllers\Client
 */
class SettingController extends Controller
{
    # ── Endpoints ─────────────────────────────────────────────────────────────

    public function show(): JsonResponse
    {
        $user = auth('api')->user();

        return json([
            'locale'              => $user->locale ?? config('app.locale'),
            'allow_notifications' => (bool) ($user->allow_notifications ?? true),
        ], __('Settings retrieved successfully'));
    }

    public function update(UpdateSettingRequest $request): JsonResponse
    {
        $user = auth('api')->user();
        $user->update($request->validated());

        if ($request->has('locale')) {
            app()->setLocale($request->input('locale'));
        }

        return json(ProfileResource::make($user->fresh()), __('Profile settings updated successfully'));
    }
}
