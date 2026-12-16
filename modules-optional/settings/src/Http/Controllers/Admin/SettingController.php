<?php

declare(strict_types=1);

namespace Modules\Settings\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Settings\Http\Requests\Admin\SettingRequest;
use Modules\Settings\Services\SettingService;

/**
 * Admin settings — thin delegation.
 */
class SettingController extends Controller
{
    public function __construct(
        private readonly SettingService $service,
    ) {}

    public function index(): JsonResponse
    {
        return $this->service->index();
    }

    public function update(SettingRequest $request): JsonResponse
    {
        return $this->service->update($request);
    }
}
