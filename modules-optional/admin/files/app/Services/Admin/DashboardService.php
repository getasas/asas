<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Contracts\Cache\SmartCacheInterface;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Dashboard metrics service.
 *
 * Returns key metrics with short-lived caching.
 * Aggregated via efficient SQL counts — no N+1.
 *
 * @package App\Services\Admin
 */
class DashboardService
{
    # ── Constructor ───────────────────────────────────────────────────────────

    public function __construct(
        private readonly SmartCacheInterface $cache,
    ) {}

    # ── Public API ────────────────────────────────────────────────────────────

    /**
     * Return dashboard metrics.
     */
    public function index(): JsonResponse
    {
        $data = $this->cache->remember('admin:dashboard', ['users', 'transactions'], function () {
            return [
                'users' => [
                    'total'     => User::count(),
                    'active'    => User::where('is_active', true)->count(),
                    'today'     => User::whereDate('created_at', today())->count(),
                    'this_week' => User::where('created_at', '>=', now()->startOfWeek())->count(),
                ],
                'system' => [
                    'php_version'     => PHP_VERSION,
                    'laravel_version' => app()->version(),
                    'environment'     => app()->environment(),
                ],
            ];
        }, ttl: 60);

        return json($data, __('Dashboard metrics retrieved'));
    }
}
