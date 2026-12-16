<?php

declare(strict_types=1);

namespace Modules\Media\Mutators;

class MediaMutator
{
    public function __construct(private array $keys, private $model) {}

    public function setKeys(array|string $keys): void
    {
        $this->keys = is_array($keys) ? $keys : [];
    }

    public function setModel($model): void
    {
        $this->model = $model;
    }

    public function __get(string $name): array|string|null
    {
        if (
            ! is_array($this->keys)
            || ! array_key_exists($name, $this->keys)
            || ! $this->model
            || ! method_exists($this->model, 'getMediaUrl')
        ) {
            return null;
        }

        return $this->model->getMediaUrl($name);
    }
}
