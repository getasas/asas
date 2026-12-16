<?php

declare(strict_types=1);

namespace Modules\GeoCity\Http\Controllers\Admin;

use App\Core\Controller\BaseCRUDController;
use App\Support\Modules\ModelRelations;
use Modules\GeoCity\Http\Requests\CityRequest;
use Modules\GeoCity\Http\Resources\CityDetailsResource;
use Modules\GeoCity\Http\Resources\CityResource;
use Modules\GeoCity\Models\City;
use Modules\GeoCity\Services\CityService;

class CityController extends BaseCRUDController
{
    public function __construct(CityService $service)
    {
        # region comes from the geo-region link, when installed
        $relations = ModelRelations::existing(City::class, ['translations', 'country.translations', 'region.translations'], ['region']);

        parent::__construct([
            'service'       => $service,
            'model'         => City::class,
            'with'          => $relations,
            'load'          => $relations,
            'storeRequest'  => CityRequest::class,
            'updateRequest' => CityRequest::class,
            'indexResource' => CityResource::class,
            'showResource'  => CityDetailsResource::class,
        ]);
    }
}
