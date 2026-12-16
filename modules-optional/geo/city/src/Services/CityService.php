<?php

declare(strict_types=1);

namespace Modules\GeoCity\Services;

use App\Core\Service\BaseCRUDService;
use App\Core\Traits\SyncsTranslations;
use Modules\GeoCity\Models\City;

class CityService extends BaseCRUDService
{
    use SyncsTranslations;

    public function __construct()
    {
        parent::__construct(new City);
    }
}
