<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Http\Controllers\Admin;

use App\Core\Controller\BaseCRUDController;
use Illuminate\Http\JsonResponse;
use Modules\FeatureFlags\Http\Requests\FeatureFlagRequest;
use Modules\FeatureFlags\Http\Resources\FeatureFlagDetailsResource;
use Modules\FeatureFlags\Http\Resources\FeatureFlagResource;
use Modules\FeatureFlags\Models\FeatureFlag;
use Modules\FeatureFlags\Services\FeatureFlagAdminService;

/**
 * Admin feature flag management — config-driven with toggle endpoint.
 */
class FeatureFlagController extends BaseCRUDController
{
    private readonly FeatureFlagAdminService $featureFlagService;

    public function __construct(FeatureFlagAdminService $service)
    {
        $this->featureFlagService = $service;

        parent::__construct([
            'service'       => $service,
            'model'         => FeatureFlag::class,
            'with'          => [],
            'load'          => [],
            'storeRequest'  => FeatureFlagRequest::class,
            'updateRequest' => FeatureFlagRequest::class,
            'indexResource' => FeatureFlagResource::class,
            'showResource'  => FeatureFlagDetailsResource::class,
        ]);
    }

    # ── Extra Endpoints ───────────────────────────────────────────────────────

    /**
     * Toggle a feature flag's enabled state.
     */
    public function toggle(int $id): JsonResponse
    {
        return $this->featureFlagService->toggleFlag($id);
    }
}
