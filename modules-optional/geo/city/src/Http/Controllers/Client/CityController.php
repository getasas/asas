<?php

declare(strict_types=1);

namespace Modules\GeoCity\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Support\Modules\ModelRelations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Geo\Support\GeoList;
use Modules\GeoCity\Models\City;

class CityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $byRegion = ModelRelations::has(City::class, 'region') ? $request->get('region_id') : null;

        $query = City::query()
            ->with('translations')
            ->where('is_active', true)
            ->when($request->get('country_id'), fn ($q, $v) => $q->where('country_id', $v))
            ->when($byRegion, fn ($q, $v) => $q->where('region_id', $v))
            ->orderBy('sort_order');

        return GeoList::respond($request, $query, 'cities');
    }
}
