<?php

declare(strict_types=1);

namespace Modules\GeoDistrict\Http\Controllers\Admin;

use App\Core\Controller\BaseCRUDController;
use Modules\GeoDistrict\Http\Requests\DistrictRequest;
use Modules\GeoDistrict\Http\Resources\DistrictDetailsResource;
use Modules\GeoDistrict\Http\Resources\DistrictResource;
use Modules\GeoDistrict\Models\District;
use Modules\GeoDistrict\Services\DistrictService;

class DistrictController extends BaseCRUDController
{
    public function __construct(DistrictService $service)
    {
        parent::__construct([
            'service'       => $service,
            'model'         => District::class,
            'with'          => ['translations', 'city.translations'],
            'load'          => ['translations', 'city.translations'],
            'storeRequest'  => DistrictRequest::class,
            'updateRequest' => DistrictRequest::class,
            'indexResource' => DistrictResource::class,
            'showResource'  => DistrictDetailsResource::class,
        ]);
    }
}
