<?php

declare(strict_types=1);

namespace Modules\StaticPages\Http\Controllers\Admin;

use App\Core\Controller\BaseCRUDController;
use Modules\StaticPages\Http\Requests\StaticPageRequest;
use Modules\StaticPages\Http\Resources\StaticPageDetailsResource;
use Modules\StaticPages\Http\Resources\StaticPageResource;
use Modules\StaticPages\Models\StaticPage;
use Modules\StaticPages\Services\StaticPageService;

/**
 * Admin static page management — config-driven.
 */
class StaticPageController extends BaseCRUDController
{
    public function __construct(StaticPageService $service)
    {
        parent::__construct([
            'service'       => $service,
            'model'         => StaticPage::class,
            'with'          => ['translations'],
            'load'          => ['translations'],
            'storeRequest'  => StaticPageRequest::class,
            'updateRequest' => StaticPageRequest::class,
            'indexResource' => StaticPageResource::class,
            'showResource'  => StaticPageDetailsResource::class,
        ]);
    }
}
