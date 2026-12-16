<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shared\Auth\ForgotPasswordRequest;
use App\Http\Requests\Shared\Auth\LoginCodeRequest;
use App\Http\Requests\Shared\Auth\LoginCodeVerifyRequest;
use App\Http\Requests\Shared\Auth\LoginRequest;
use App\Http\Requests\Shared\Auth\LogoutRequest;
use App\Http\Requests\Shared\Auth\RegisterRequest;
use App\Http\Requests\Shared\Auth\ResendCodeRequest;
use App\Http\Requests\Shared\Auth\ResetPasswordRequest;
use App\Http\Requests\Shared\Auth\VerifyRequest;
use App\Services\Shared\Auth\AuthService;
use Illuminate\Http\JsonResponse;

/**
 * Authentication controller — thin delegation layer.
 *
 * Validates via Form Requests and delegates ALL business logic
 * to AuthService. No inline validation, no business rules,
 * no direct model access.
 *
 * @package App\Http\Controllers\Api\V1\Shared
 *
 * @see AuthService
 */
class AuthController extends Controller
{
    # ── Constructor ───────────────────────────────────────────────────────────

    public function __construct(
        private readonly AuthService $service,
    ) {}

    # ── Public (No Auth) ──────────────────────────────────────────────────────

    public function login(LoginRequest $request): JsonResponse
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

    public function register(RegisterRequest $request): JsonResponse
    {
        return $this->service->register($request->validated());
    }

    public function verify(VerifyRequest $request): JsonResponse
    {
        return $this->service->verify($request->validated());
    }

    public function resendCode(ResendCodeRequest $request): JsonResponse
    {
        return $this->service->resendCode($request->validated());
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        return $this->service->forgotPassword($request->validated());
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        return $this->service->resetPassword($request->validated());
    }

    # ── Protected (Requires Auth) ─────────────────────────────────────────────

    public function logout(LogoutRequest $request): JsonResponse
    {
        return $this->service->logout($request->validated());
    }

    public function refresh(): JsonResponse
    {
        return $this->service->refresh();
    }
}
