<?php

declare(strict_types=1);

namespace Modules\Settings\Services;

use App\Infrastructure\Cache\VersionCounter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Settings\Models\AppConfig;

/**
 * Settings management service.
 *
 * Handles grouped settings retrieval and bulk upsert with cache invalidation.
 * Not extending BaseCRUDService because settings are key-value pairs,
 * not standard model CRUD.
 *
 * @package Modules\Settings\Services
 */
class SettingService
{
    # ── Constructor ───────────────────────────────────────────────────────────

    public function __construct(
        private readonly VersionCounter $versionCounter,
    ) {}

    # ── Public API ────────────────────────────────────────────────────────────

    /**
     * List all settings grouped by category.
     */
    public function index(): JsonResponse
    {
        $settings = AppConfig::query()
            ->orderBy('group')
            ->orderBy('key')
            ->get()
            ->groupBy('group');

        return json($settings, __('Settings retrieved'));
    }

    /**
     * Bulk update settings.
     */
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validated();

        foreach ($validated['settings'] as $setting) {
            AppConfig::updateOrCreate(
                ['key' => $setting['key']],
                ['value' => $setting['value']],
            );
        }

        # Invalidate bootstrap cache so clients get fresh config
        $this->versionCounter->bump('bootstrap');

        return json(null, __('Settings updated successfully'));
    }
}
