<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\General\UploadMediaRequest;
use App\Services\Client\Commands\GeneralCommandService;
use Illuminate\Http\JsonResponse;

/**
 * Client general utility endpoints.
 *
 * Handles media uploads (the contact form lives in the contact module).
 * Delegates all logic to GeneralCommandService.
 *
 * @package App\Http\Controllers\Api\V1\Client
 */
class GeneralController extends Controller
{
    # ── Constructor ───────────────────────────────────────────────────────────

    public function __construct(
        private readonly GeneralCommandService $commands,
    ) {}

    # ── Endpoints ─────────────────────────────────────────────────────────────

    public function uploadMedia(UploadMediaRequest $request): JsonResponse
    {
        return $this->commands->uploadMedia($request->validated(), $request->file('file'));
    }
}
