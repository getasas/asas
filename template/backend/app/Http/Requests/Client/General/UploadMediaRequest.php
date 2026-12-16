<?php

declare(strict_types=1);

namespace App\Http\Requests\Client\General;

use App\Http\Requests\ApiMasterRequest;

class UploadMediaRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $maxKb = (int) config('media.max_upload_size', 10240);
        $mimes = implode(',', config('media.allowed_mimes', ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'mp4']));

        return [
            'file' => ['required', 'file', "max:{$maxKb}", "mimes:{$mimes}"],
            'type' => ['nullable', 'string', 'in:image,document,video,audio'],
        ];
    }

    public function attributes(): array
    {
        return [
            'file' => __('File'),
            'type' => __('File Type'),
        ];
    }
}
