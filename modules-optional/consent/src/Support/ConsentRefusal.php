<?php

declare(strict_types=1);

namespace Modules\Consent\Support;

use Illuminate\Http\JsonResponse;
use Modules\Consent\Models\ConsentDocument;
use Modules\Consent\Services\ConsentService;

/** The one answer a client app handles: CONSENT_REQUIRED and the versions to accept. */
final class ConsentRefusal
{
    /** @param  list<string>  $kinds */
    public static function make(ConsentService $service, array $kinds, string $message, int $status): JsonResponse
    {
        $documents = $service->current()->only($kinds)->map(fn (ConsentDocument $d): array => [
            'id'      => $d->getKey(),
            'kind'    => $d->kind,
            'version' => $d->number,
            'title'   => $d->text('title'),
        ])->values()->all();

        return json(['error_code' => 'CONSENT_REQUIRED', 'documents' => $documents], $message, status: 'fail', headerStatus: $status);
    }
}
