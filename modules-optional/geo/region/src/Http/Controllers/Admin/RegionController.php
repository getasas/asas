<?php

declare(strict_types=1);

namespace Modules\GeoRegion\Http\Controllers\Admin;

use App\Core\Controller\BaseCRUDController;
use Modules\GeoRegion\Http\Requests\RegionRequest;
use Modules\GeoRegion\Http\Resources\RegionDetailsResource;
use Modules\GeoRegion\Http\Resources\RegionResource;
use Modules\GeoRegion\Models\Region;
use Modules\GeoRegion\Services\RegionService;

class RegionController extends BaseCRUDController
{
    public function __construct(RegionService $service)
    {
        parent::__construct([
            'service'       => $service,
            'model'         => Region::class,
            'with'          => ['translations', 'country.translations'],
            'load'          => ['translations', 'country.translations'],
            'storeRequest'  => RegionRequest::class,
            'updateRequest' => RegionRequest::class,
            'indexResource' => RegionResource::class,
            'showResource'  => RegionDetailsResource::class,
        ]);
    }
}
