<?php

declare(strict_types=1);

namespace Modules\StaticPages\Services;

use App\Core\Service\BaseCRUDService;
use App\Core\Traits\SyncsTranslations;
use Modules\StaticPages\Models\FAQ;

/**
 * FAQ CRUD service — handles read + write in a single class.
 *
 * @package App\Services\Admin
 */
class FAQService extends BaseCRUDService
{
    use SyncsTranslations;

    public function __construct()
    {
        parent::__construct(new FAQ);
    }
}
