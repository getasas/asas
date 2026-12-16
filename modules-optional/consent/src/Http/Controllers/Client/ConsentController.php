<?php

declare(strict_types=1);

namespace Modules\Consent\Http\Controllers\Client;

use Illuminate\Http\JsonResponse;
use Modules\Consent\Http\Requests\AcceptRequest;
use Modules\Consent\Http\Resources\DocumentResource;
use Modules\Consent\Models\ConsentAcceptance;
use Modules\Consent\Models\ConsentDocument;
use Modules\Consent\Services\ConsentService;

class ConsentController
{
    public function __construct(private readonly ConsentService $service) {}

    /** Public: the published text of each kind. */
    public function documents(): JsonResponse
    {
        return json(DocumentResource::collection($this->service->current()->values())->resolve());
    }

    public function show(): JsonResponse
    {
        return json($this->state((int) auth('api')->id()));
    }

    public function accept(AcceptRequest $request): JsonResponse
    {
        $userId = (int) auth('api')->id();

        $this->service->accept($userId, $request->validated('consents'));

        return json($this->state($userId), __('Thank you, your acceptance was recorded.'));
    }

    /** @return array<string, mixed> each current version and whether the user's acceptance still counts */
    private function state(int $userId): array
    {
        $pending  = $this->service->pendingKinds($userId);
        $accepted = ConsentAcceptance::query()->where('user_id', $userId)->orderBy('number')->get()->toBase()->keyBy('kind');

        return [
            'required'  => $pending !== [],
            'documents' => $this->service->current()->values()->map(function (ConsentDocument $d) use ($pending, $accepted): array {
                $last = $accepted->get($d->kind);

                return [
                    'id'               => $d->getKey(),
                    'kind'             => $d->kind,
                    'version'          => $d->number,
                    'title'            => $d->text('title'),
                    'accepted'         => ! in_array($d->kind, $pending, true),
                    'accepted_version' => $last?->number,
                    'accepted_at'      => $last?->accepted_at->toDateTimeString(),
                ];
            })->all(),
        ];
    }
}
