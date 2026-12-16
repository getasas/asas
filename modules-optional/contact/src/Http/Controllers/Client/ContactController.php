<?php

declare(strict_types=1);

namespace Modules\Contact\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Contact\Http\Requests\ContactRequest;
use Modules\Contact\Services\ContactSubmitService;

/**
 * Public contact form: thin delegation to ContactSubmitService.
 */
class ContactController extends Controller
{
    public function __construct(
        private readonly ContactSubmitService $service,
    ) {}

    public function store(ContactRequest $request): JsonResponse
    {
        return $this->service->submit($request->validated());
    }
}
