<?php

declare(strict_types=1);

namespace Modules\Geo\Http\Controllers\Admin;

use App\Core\Controller\BaseCRUDController;
use Modules\Geo\Http\Requests\CountryRequest;
use Modules\Geo\Http\Resources\CountryDetailsResource;
use Modules\Geo\Http\Resources\CountryResource;
use Modules\Geo\Models\Country;
use Modules\Geo\Services\CountryService;

/**
 * Admin country management — config-driven, zero method declarations.
 */
class CountryController extends BaseCRUDController
{
    public function __construct(CountryService $service)
    {
        parent::__construct([
            'service'       => $service,
            'model'         => Country::class,
            'with'          => ['translations'],
            'load'          => ['translations'],
            'storeRequest'  => CountryRequest::class,
            'updateRequest' => CountryRequest::class,
            'indexResource' => CountryResource::class,
            'showResource'  => CountryDetailsResource::class,
        ]);
    }
}
