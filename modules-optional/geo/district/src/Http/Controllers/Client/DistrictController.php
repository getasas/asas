<?php

declare(strict_types=1);

namespace Modules\GeoDistrict\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Geo\Support\GeoList;
use Modules\GeoDistrict\Models\District;

class DistrictController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = District::query()
            ->with('translations')
            ->where('is_active', true)
            ->when($request->get('city_id'), fn ($q, $v) => $q->where('city_id', $v))
            ->orderBy('sort_order');

        return GeoList::respond($request, $query, 'districts');
    }
}
