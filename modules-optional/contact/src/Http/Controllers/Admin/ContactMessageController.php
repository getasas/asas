<?php

declare(strict_types=1);

namespace Modules\Contact\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Contact\Http\Requests\ReplyContactMessageRequest;
use Modules\Contact\Http\Resources\ContactMessageDetailsResource;
use Modules\Contact\Http\Resources\ContactMessageResource;
use Modules\Contact\Services\ContactMessageService;

/**
 * Admin contact message management — thin delegation.
 */
class ContactMessageController extends Controller
{
    public function __construct(
        private readonly ContactMessageService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->service->index($request, [], ContactMessageResource::class);
    }

    public function show(int $id): JsonResponse
    {
        return $this->service->show($id, ['replier'], ContactMessageDetailsResource::class);
    }

    public function reply(ReplyContactMessageRequest $request, int $id): JsonResponse
    {
        return $this->service->reply($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->service->destroy($id);
    }
}
