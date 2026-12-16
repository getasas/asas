<?php

declare(strict_types=1);

namespace Modules\GeoRegion\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Geo\Support\GeoList;
use Modules\GeoRegion\Models\Region;

class RegionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Region::query()
            ->with('translations')
            ->where('is_active', true)
            ->when($request->get('country_id'), fn ($q, $v) => $q->where('country_id', $v))
            ->orderBy('sort_order');

        return GeoList::respond($request, $query, 'regions');
    }
}
