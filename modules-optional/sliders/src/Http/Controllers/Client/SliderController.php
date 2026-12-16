<?php

declare(strict_types=1);

namespace Modules\Sliders\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Sliders\Http\Requests\SliderListRequest;
use Modules\Sliders\Services\SliderQueryService;

/**
 * Public banner listing: thin delegation to SliderQueryService.
 */
class SliderController extends Controller
{
    public function __construct(
        private readonly SliderQueryService $service,
    ) {}

    public function index(SliderListRequest $request): JsonResponse
    {
        $providerId = $request->validated('provider_id');

        return $this->service->sliders(
            (string) ($request->validated('placement') ?? 'home'),
            $providerId === null ? null : (int) $providerId,
        );
    }
}
