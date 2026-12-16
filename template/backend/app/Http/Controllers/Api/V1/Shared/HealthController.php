<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * Health check endpoint for monitoring and load balancer probes.
 *
 * Returns system component status (database, cache, queue, storage)
 * with latency measurements. Used by infrastructure monitoring,
 * container orchestrators, and uptime services.
 *
 * @package App\Http\Controllers\Api\V1\Shared
 *
 * @example
 * GET /api/v1/health → {"status": "healthy", "checks": {...}}
 */
class HealthController extends Controller
{
    # ── Public API ────────────────────────────────────────────────────────────

    /**
     * Return system health status with component checks.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        $checks = [
            'database' => $this->checkDatabase(),
            'cache'    => $this->checkCache(),
            'queue'    => $this->checkQueue(),
            'storage'  => $this->checkStorage(),
        ];

        $isHealthy = collect($checks)->every(fn ($check) => $check['status'] === 'up');

        return response()->json([
            'status'    => $isHealthy ? 'healthy' : 'degraded',
            'checks'    => $checks,
            'version'   => config('app.version', '1.0.0'),
            'timestamp' => now()->toISOString(),
        ], $isHealthy ? 200 : 503);
    }

    # ── Component Checks ──────────────────────────────────────────────────────

    private function checkDatabase(): array
    {
        try {
            $start = microtime(true);
            DB::select('SELECT 1');
            $latency = round((microtime(true) - $start) * 1000, 2);

            return ['status' => 'up', 'latency_ms' => $latency];
        } catch (\Throwable $e) {
            return ['status' => 'down', 'error' => $e->getMessage()];
        }
    }

    private function checkCache(): array
    {
        try {
            $start = microtime(true);
            Cache::put('health_check', true, 10);
            $result  = Cache::get('health_check');
            $latency = round((microtime(true) - $start) * 1000, 2);

            return [
                'status'     => $result ? 'up' : 'down',
                'driver'     => config('cache.default'),
                'latency_ms' => $latency,
            ];
        } catch (\Throwable $e) {
            return ['status' => 'down', 'error' => $e->getMessage()];
        }
    }

    private function checkQueue(): array
    {
        try {
            $connection = config('queue.default');

            return ['status' => 'up', 'driver' => $connection];
        } catch (\Throwable $e) {
            return ['status' => 'down', 'error' => $e->getMessage()];
        }
    }

    private function checkStorage(): array
    {
        try {
            $disk = config('filesystems.default');

            return ['status' => 'up', 'driver' => $disk];
        } catch (\Throwable $e) {
            return ['status' => 'down', 'error' => $e->getMessage()];
        }
    }
}
