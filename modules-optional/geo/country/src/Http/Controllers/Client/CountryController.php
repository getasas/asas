<?php

declare(strict_types=1);

namespace Modules\Geo\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Geo\Models\Country;
use Modules\Geo\Support\GeoList;

class CountryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Country::query()->with('translations')->where('is_active', true)->latest();

        return GeoList::respond($request, $query, 'countries');
    }
}
