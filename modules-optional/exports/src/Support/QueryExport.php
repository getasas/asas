<?php

declare(strict_types=1);

namespace Modules\Exports\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Exports\Contracts\ExportList;

/** For a list that owns its query: rows are walked by primary key, newest first, in chunks. */
abstract class QueryExport implements ExportList
{
    private const CHUNK = 500;

    /**
     * The filtered query, with the relations the columns read. Any order it sets is replaced.
     *
     * @param  array<string, mixed>  $filters  already validated
     */
    abstract public function query(array $filters, User $actor): Builder;

    public function attributes(): array
    {
        return [];
    }

    public function count(array $filters, User $actor): int
    {
        return $this->query($filters, $actor)->toBase()->getCountForPagination();
    }

    public function rows(array $filters, User $actor): iterable
    {
        return $this->query($filters, $actor)->reorder()->lazyByIdDesc(self::CHUNK);
    }
}
