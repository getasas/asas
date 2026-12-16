<?php

declare(strict_types=1);

namespace Modules\Contact\Services;

use Illuminate\Http\JsonResponse;
use Modules\Contact\Models\ContactMessage;

/**
 * Stores a contact message sent from the public form.
 */
class ContactSubmitService
{
    public function submit(array $data): JsonResponse
    {
        ContactMessage::create($data);

        return json(null, __('Your message has been sent successfully'));
    }
}
