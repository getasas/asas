<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Http\Requests;

use App\Http\Requests\ApiMasterRequest;

/** A reply, from the user or from staff. */
class ReplyTicketRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'message'       => ['nullable', 'string', 'max:'.(int) config('support-tickets.max_length', 5000)],
            'attachments'   => ['sometimes', 'array', 'max:'.(int) config('support-tickets.max_attachments', 5)],
            'attachments.*' => ['string', 'max:255'],
            'client_token'  => ['nullable', 'string', 'max:64'],
        ];
    }

    public function attributes(): array
    {
        return [
            'message'       => __('Message'),
            'attachments'   => __('Attachments'),
            'attachments.*' => __('Attachment'),
            'client_token'  => __('Request token'),
        ];
    }
}
