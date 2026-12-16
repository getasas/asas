<?php

declare(strict_types=1);

namespace App\Services\Client\Commands;

use App\Support\Modules\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Modules\Media\Services\FileUploadService;

class GeneralCommandService
{
    public function __construct(
        private readonly FileUploadService $uploads,
    ) {}

    public function uploadMedia(array $data, UploadedFile $file): JsonResponse
    {
        $collection = $data['type'] ?? 'general';
        $media      = $this->uploads->upload(null, $file, $collection, CurrentUser::get());

        return json(
            $this->uploads->toUploadPayload($media),
            __('File uploaded successfully'),
            headerStatus: 201,
        );
    }
}
