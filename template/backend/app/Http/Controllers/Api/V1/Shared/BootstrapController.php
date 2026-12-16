<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Controller;
use App\Infrastructure\Config\BootstrapConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Delivers server-driven configuration to clients on app startup.
 *
 * Single endpoint returning feature flags, version info,
 * maintenance status, and UI config — everything a client needs to
 * initialize without multiple API calls.
 *
 * @package App\Http\Controllers\Api\V1\Shared
 *
 * @see BootstrapConfigService
 *
 * @example
 * GET /api/v1/config/bootstrap?platform=ios&version=2.3.0
 */
class BootstrapController extends Controller
{
    # ── Constructor ───────────────────────────────────────────────────────────

    public function __construct(
        private readonly BootstrapConfigService $bootstrap,
    ) {}

    # ── Endpoints ─────────────────────────────────────────────────────────────

    /**
     * Return the bootstrap configuration payload.
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $platform = $request->get('platform', $request->header('X-Platform', 'web'));
        $version  = $request->get('version', $request->header('X-App-Version', '1.0.0'));

        $data = $this->bootstrap->getBootstrap($platform, $version);

        return json($data, __('Bootstrap configuration retrieved'));
    }
}
