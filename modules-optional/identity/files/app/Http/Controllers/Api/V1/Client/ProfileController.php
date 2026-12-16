<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\Profile\ChangeContactRequest;
use App\Http\Requests\Client\Profile\ConfirmContactRequest;
use App\Http\Requests\Client\Profile\DeleteAccountRequest;
use App\Http\Requests\Client\Profile\UpdateProfileRequest;
use App\Services\Client\ContactChangeService;
use App\Services\Client\ProfileService;
use Illuminate\Http\JsonResponse;

/**
 * Client profile endpoints — thin delegation.
 *
 * @package App\Http\Controllers\Api\V1\Client
 */
class ProfileController extends Controller
{
    public function __construct(
        private readonly ProfileService $service,
        private readonly ContactChangeService $contact,
    ) {}

    public function show(): JsonResponse
    {
        return $this->service->show();
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        return $this->service->update($request);
    }

    public function changeContact(ChangeContactRequest $request): JsonResponse
    {
        return $this->contact->request($request->user(), $request->validated('type'), $request->validated('value'));
    }

    public function confirmContact(ConfirmContactRequest $request): JsonResponse
    {
        return $this->contact->confirm($request->user(), $request->validated('token'), $request->validated('code'));
    }

    public function deleteAccount(DeleteAccountRequest $request): JsonResponse
    {
        return $this->service->deleteAccount($request);
    }
}
