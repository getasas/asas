<?php

declare(strict_types=1);

namespace Modules\StaticPages\Http\Controllers\Admin;

use App\Core\Controller\BaseCRUDController;
use Modules\StaticPages\Http\Requests\FAQRequest;
use Modules\StaticPages\Http\Resources\FAQDetailsResource;
use Modules\StaticPages\Http\Resources\FAQResource;
use Modules\StaticPages\Models\FAQ;
use Modules\StaticPages\Services\FAQService;

/**
 * Admin FAQ management — config-driven, zero method declarations.
 */
class FAQController extends BaseCRUDController
{
    public function __construct(FAQService $service)
    {
        parent::__construct([
            'service'       => $service,
            'model'         => FAQ::class,
            'with'          => ['translations'],
            'load'          => ['translations'],
            'storeRequest'  => FAQRequest::class,
            'updateRequest' => FAQRequest::class,
            'indexResource' => FAQResource::class,
            'showResource'  => FAQDetailsResource::class,
        ]);
    }
}
