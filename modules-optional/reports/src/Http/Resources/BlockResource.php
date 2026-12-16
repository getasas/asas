<?php

declare(strict_types=1);

namespace Modules\Reports\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Reports\Models\UserBlock;

/**
 * One person the user blocked in the list: the id (to unblock) and a first name, nothing else. A block can be made on any
 * active id, so the list must not become a way to read names.
 *
 * @mixin UserBlock
 */
class BlockResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'user'       => ['id' => (int) $this->blocked_id, 'first_name' => self::firstName($this->blocked?->full_name)],
            'blocked_at' => $this->created_at?->toIso8601String(),
        ];
    }

    private static function firstName(?string $name): ?string
    {
        $first = preg_split('/\\s+/u', trim((string) $name), 2)[0] ?? '';

        return $first === '' ? null : $first;
    }
}
