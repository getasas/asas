<?php

declare(strict_types=1);

namespace Modules\Commission\Models;

use LogicException;

/** A tax document and what it is made of are never edited or deleted: a mistake is corrected by a credit note. */
trait Immutable
{
    /** Columns that may still change after the row exists. */
    protected function mutableColumns(): array
    {
        return [];
    }

    protected static function bootImmutable(): void
    {
        static::updating(function ($model): void {
            $changed = array_diff(array_keys($model->getDirty()), ['updated_at'], $model->mutableColumns());

            if ($changed !== []) {
                throw new LogicException(class_basename($model).' is immutable once issued.');
            }
        });

        static::deleting(function ($model): void {
            throw new LogicException(class_basename($model).' cannot be deleted.');
        });
    }
}
