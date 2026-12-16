<?php

declare(strict_types=1);

namespace Modules\StaticPages\Services;

use App\Core\Service\BaseCRUDService;
use App\Core\Traits\SyncsTranslations;
use Modules\StaticPages\Models\StaticPage;

/**
 * Static Page CRUD service.
 *
 * @package App\Services\Admin
 */
class StaticPageService extends BaseCRUDService
{
    use SyncsTranslations;

    public function __construct()
    {
        parent::__construct(new StaticPage);
    }
}
