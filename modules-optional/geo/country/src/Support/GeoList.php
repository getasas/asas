<?php

declare(strict_types=1);

namespace Modules\Geo\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public list response shared by the geo levels: paginated by default, all rows with paginate=false.
 */
final class GeoList
{
    public static function respond(Request $request, Builder $query, string $wrap): JsonResponse
    {
        if (in_array($request->get('paginate'), ['false', '0'], true)) {
            return json($query->get(), __('Data retrieved successfully'));
        }

        $perPage = max(1, min((int) ($request->get('per_page') ?? 15), 100));

        JsonResource::wrap($wrap);

        return json(JsonResource::collection($query->paginate($perPage))->response()->getData(), __('Data retrieved successfully'));
    }
}
