<?php

namespace Modules\Media\Http\Requests\Media;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class MediaUploadRequest extends ApiMasterRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:'.config('media.max_upload_size'),
                'mimes:'.implode(',', config('media.allowed_mimes')),
            ],
            'collection' => [
                'required',
                'string',
                'max:255',
            ],
        ];
    }
}
