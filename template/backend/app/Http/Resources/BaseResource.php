<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Generic base resource, part of the shell (not the admin module).
 */
abstract class BaseResource extends JsonResource
{
    protected function date(mixed $value, bool $dateOnly = false): ?string
    {
        if ($value === null) {
            return null;
        }

        return $dateOnly
            ? $value->toDateString()
            : $value->toDateTimeString();
    }

    protected function relationSummary(string $relation, array $fields = ['id', 'name']): mixed
    {
        return $this->whenLoaded($relation, function () use ($relation, $fields): ?array {
            $model = $this->{$relation};

            if ($model instanceof Collection) {
                return $model->map->only($fields)->all();
            }

            return $model?->only($fields);
        });
    }

    public function with(Request $request): array
    {
        return [];
    }
}
