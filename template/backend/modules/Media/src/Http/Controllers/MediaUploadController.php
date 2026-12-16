<?php

declare(strict_types=1);

namespace Modules\Media\Http\Controllers;

use App\Support\Modules\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Media\Http\Requests\Media\MediaUploadRequest;
use Modules\Media\Services\FileUploadService;

class MediaUploadController extends Controller
{
    public function __construct(
        private readonly FileUploadService $uploads,
    ) {}

    public function index(): JsonResponse
    {
        $media = $this->uploads->index(CurrentUser::get());

        return json(
            collect($media->items())->map(fn ($item) => $this->uploads->toUploadPayload($item))->all(),
            __('Media list retrieved successfully'),
        );
    }

    public function store(MediaUploadRequest $request): JsonResponse
    {
        $media = $this->uploads->upload(
            null,
            $request->file('file'),
            $request->input('collection'),
            CurrentUser::get(),
        );

        return json(
            $this->uploads->toUploadPayload($media),
            __('Media uploaded successfully'),
            headerStatus: 201,
        );
    }

    public function destroy(int|string $media_id): JsonResponse
    {
        $is_deleted = $this->uploads->delete($media_id, CurrentUser::get());

        return $is_deleted
            ? json([], __('Media deleted successfully'))
            : json([], __('Media not found'), 404);
    }

    public function clearOrphanedMedia(): JsonResponse
    {
        $is_cleared = $this->uploads->clearOrphanedMedia();

        return $is_cleared
            ? json([], __('Orphaned media cleared successfully'))
            : json([], __('No orphaned media found'), 404);
    }
}
