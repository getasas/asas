<?php

declare(strict_types=1);

namespace Modules\GeoRegion\Services;

use App\Core\Service\BaseCRUDService;
use App\Core\Traits\SyncsTranslations;
use Modules\GeoRegion\Models\Region;

class RegionService extends BaseCRUDService
{
    use SyncsTranslations;

    public function __construct()
    {
        parent::__construct(new Region);
    }
}
