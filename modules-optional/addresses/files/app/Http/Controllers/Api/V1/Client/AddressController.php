<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\Address\AddressRequest;
use App\Services\Client\Commands\AddressCommandService;
use App\Services\Client\Queries\AddressQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Client address management — thin delegation.
 *
 * @package App\Http\Controllers\Api\V1\Client
 */
class AddressController extends Controller
{
    public function __construct(
        private readonly AddressQueryService $queries,
        private readonly AddressCommandService $commands,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->queries->index($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->queries->show($id);
    }

    public function store(AddressRequest $request): JsonResponse
    {
        return $this->commands->store($request);
    }

    public function update(AddressRequest $request, int $id): JsonResponse
    {
        return $this->commands->update($request, $id);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->commands->destroy($request->user()->id, $id);
    }

    public function setDefault(Request $request, int $id): JsonResponse
    {
        return $this->commands->setDefault($request->user()->id, $id);
    }
}
