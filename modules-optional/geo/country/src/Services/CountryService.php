<?php

declare(strict_types=1);

namespace Modules\Geo\Services;

use App\Core\Service\BaseCRUDService;
use App\Core\Traits\SyncsTranslations;
use Modules\Geo\Models\Country;

/**
 * Country CRUD service.
 *
 * @package Modules\Geo
 */
class CountryService extends BaseCRUDService
{
    use SyncsTranslations;

    public function __construct()
    {
        parent::__construct(new Country);
    }
}
