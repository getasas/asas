<?php

declare(strict_types=1);

namespace Modules\Exports\Contracts;

use App\Models\User;
use Modules\Exports\Support\Column;

/**
 * One list an admin can download. Register it with `ExportLists::register()`; exports knows nothing else about it.
 *
 * Two base classes do most of the work: `AdminListExport` (the list is an admin list endpoint, so its filters are the
 * endpoint's own) and `QueryExport` (the list owns its query).
 */
interface ExportList
{
    /** Stable, lowercase with dashes: stored on every export and part of the file name. */
    public function key(): string;

    /** The name in the current language (`__('Users')`). */
    public function title(): string;

    /** The route name an admin must hold to see the list, for example `admin.users.index`. */
    public function permission(): string;

    /**
     * Validation rules of the filters. Only these keys are accepted.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array;

    /** @return array<string, string> the filters' names in the current language, for validation messages */
    public function attributes(): array;

    /** @return list<Column> headings in the current language */
    public function columns(): array;

    /** @param  array<string, mixed>  $filters  already validated */
    public function count(array $filters, User $actor): int;

    /**
     * The rows, one at a time: the whole list is never held in memory.
     *
     * @param  array<string, mixed>  $filters  already validated
     * @return iterable<mixed> each row is what the columns read
     */
    public function rows(array $filters, User $actor): iterable;
}
