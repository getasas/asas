<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;

class OpenTicketRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'subject'       => ['required', 'string', 'max:200'],
            'category_id'   => ['required', 'integer', Rule::exists('support_ticket_categories', 'id')->where('is_active', true)],
            'message'       => ['required', 'string', 'max:'.(int) config('support-tickets.max_length', 5000)],
            'attachments'   => ['sometimes', 'array', 'max:'.(int) config('support-tickets.max_attachments', 5)],
            'attachments.*' => ['string', 'max:255'],
            'record_type'   => ['nullable', 'required_with:record_id', 'string', 'max:60'],
            'record_id'     => ['nullable', 'required_with:record_type', 'integer', 'min:1'],
            'client_token'  => ['nullable', 'string', 'max:64'],
        ];
    }

    public function attributes(): array
    {
        return [
            'subject'       => __('Subject'),
            'category_id'   => __('Category'),
            'message'       => __('Message'),
            'attachments'   => __('Attachments'),
            'attachments.*' => __('Attachment'),
            'record_type'   => __('Record type'),
            'record_id'     => __('Record'),
            'client_token'  => __('Request token'),
        ];
    }
}
