<?php

declare(strict_types=1);

namespace Modules\StaticPages\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\StaticPages\Services\ContentService;

/**
 * Public FAQ and static page endpoints, thin delegation to ContentService.
 */
class ContentController extends Controller
{
    public function __construct(
        private readonly ContentService $service,
    ) {}

    public function faqs(): JsonResponse
    {
        return $this->service->faqs();
    }

    public function page(string $type): JsonResponse
    {
        return $this->service->page($type);
    }
}
