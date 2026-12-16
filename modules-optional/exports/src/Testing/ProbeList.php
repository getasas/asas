<?php

declare(strict_types=1);

namespace Modules\Exports\Testing;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Exports\Support\Column;
use Modules\Exports\Support\QueryExport;

/** For tests: a list that owns its query, with every column type and values a spreadsheet could misread. */
final class ProbeList extends QueryExport
{
    public function key(): string
    {
        return 'probe';
    }

    public function title(): string
    {
        return 'Probe';
    }

    public function permission(): string
    {
        return 'admin.users.index';
    }

    public function rules(): array
    {
        return ['name' => ['sometimes', 'string']];
    }

    public function query(array $filters, User $actor): Builder
    {
        return User::query()->when($filters['name'] ?? null, fn ($q, $name) => $q->where('full_name', $name));
    }

    public function columns(): array
    {
        return [
            Column::number('ID', fn (User $user) => $user->id),
            Column::text('Name', fn (User $user) => $user->full_name),
            Column::text('Phone', fn (User $user) => $user->phone),
            Column::money('Amount', fn () => '-1234.50'),
            Column::dateTime('Created', fn (User $user) => $user->created_at),
        ];
    }
}
