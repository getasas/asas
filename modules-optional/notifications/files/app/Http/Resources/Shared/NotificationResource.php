<?php

namespace App\Http\Resources\Shared;

use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'    => $this->id,
            'title' => $this->dataTransformer('title') ?? null,
            # 'body'          => $this->dataTransformer('body') ?? null,
            'body'       => $this->data['message']                      ?? null,
            'type'       => $this->data['payload']['notification_type'] ?? null,
            'created_at' => $this->created_at->translatedFormat('Y M d, H:i A'),
            'is_read'    => (bool) $this->read_at,
            'notify_id'  => $this->data['payload']['notify_id'] ?? null,
            # 'person_image'  => $this->data['payload']['person']['image'] ?? null,
            'additional_data' => $this->data['payload']['meta'] ?? null,
        ];
    }

    private function dataTransformer($key): ?string
    {
        if ((@$this?->data['payload'][$key] !== null) && is_array(@$this?->data['payload'][$key])) {
            return @$this?->data['payload'][$key][app()->getLocale()];
        } elseif ((@$this?->data['payload'][$key] !== null)) {
            return @$this?->data['payload'][$key];
        } else {
            return null;
        }
    }
}
