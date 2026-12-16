<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\AdminLoginRequest;
use App\Http\Requests\Shared\Auth\LoginCodeRequest;
use App\Http\Requests\Shared\Auth\LoginCodeVerifyRequest;
use App\Http\Requests\Shared\Auth\LogoutRequest;
use App\Services\Admin\Auth\AdminAuthService;
use Illuminate\Http\JsonResponse;

/**
 * Admin authentication controller — thin delegation layer.
 *
 * @see AdminAuthService
 */
class AuthController extends Controller
{
    # ── Constructor ───────────────────────────────────────────────────────────

    public function __construct(
        private readonly AdminAuthService $service,
    ) {}

    # ── Endpoints ─────────────────────────────────────────────────────────────

    public function login(AdminLoginRequest $request): JsonResponse
    {
        return $this->service->login($request->validated());
    }

    public function requestLoginCode(LoginCodeRequest $request): JsonResponse
    {
        return $this->service->requestLoginCode($request->validated());
    }

    public function verifyLoginCode(LoginCodeVerifyRequest $request): JsonResponse
    {
        return $this->service->verifyLoginCode($request->validated());
    }

    public function logout(LogoutRequest $request): JsonResponse
    {
        return $this->service->logout($request->validated());
    }
}
