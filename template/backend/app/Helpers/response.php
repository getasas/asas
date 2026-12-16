<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

if (! function_exists('json')) {
    function json(mixed $data = null, ?string $message = '', string $status = 'success', int $headerStatus = 200): JsonResponse
    {
        return response()->json([
            'status'  => $status,
            'message' => is_string($data) ? $data : $message,
            'data'    => is_string($data) ? null : $data,
        ], $headerStatus);
    }
}

if (! function_exists('isApi')) {
    function isApi($request): bool
    {
        # WHY: Consolidate JSON negotiation nuances across stacks.
        return $request->expectsJson() || $request->wantsJson() || Str::startsWith($request->path(), 'api/');
    }
}
