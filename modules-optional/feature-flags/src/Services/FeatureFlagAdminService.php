<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Services;

use App\Contracts\FeatureFlags\FeatureFlagServiceInterface;
use App\Core\Service\BaseCRUDService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FeatureFlags\Models\FeatureFlag;

/**
 * Feature flag CRUD service.
 *
 * Invalidates the flag cache on every mutation to ensure fresh
 * evaluation of feature toggles across the system.
 *
 * @package Modules\FeatureFlags\Services
 */
class FeatureFlagAdminService extends BaseCRUDService
{
    public function __construct()
    {
        parent::__construct(new FeatureFlag);
    }

    # ── Hooks ─────────────────────────────────────────────────────────────────

    /**
     * Invalidate flag cache after any mutation.
     */
    public function afterSave(Request $request, Model $model): void
    {
        app(FeatureFlagServiceInterface::class)->invalidate();
    }

    /**
     * Invalidate flag cache after deletion.
     */
    public function afterDestroy(Model $model): void
    {
        app(FeatureFlagServiceInterface::class)->invalidate();
    }

    # ── Extra Operations ──────────────────────────────────────────────────────

    /**
     * Toggle a flag's enabled state and invalidate cache.
     */
    public function toggleFlag(int $id): JsonResponse
    {
        $flag             = $this->resolveModelOrFail($id);
        $flag->is_enabled = ! $flag->is_enabled;
        $flag->save();

        app(FeatureFlagServiceInterface::class)->invalidate();

        return json($flag, __('Feature flag toggled'));
    }
}
