<?php

declare(strict_types=1);

namespace Modules\GeoDistrict\Services;

use App\Core\Service\BaseCRUDService;
use App\Core\Traits\SyncsTranslations;
use Modules\GeoDistrict\Models\District;

class DistrictService extends BaseCRUDService
{
    use SyncsTranslations;

    public function __construct()
    {
        parent::__construct(new District);
    }
}
