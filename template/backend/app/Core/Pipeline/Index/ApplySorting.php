<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Index;

use Closure;
use Illuminate\Support\Str;

/**
 * Applies sorting to the index query from request parameters.
 *
 * Supports sorting on regular columns and translated columns
 * (via correlated subquery). Only fields the model whitelists are
 * used: `$sortableFields`, or `$searchableFields` when the model has
 * no `$sortableFields`. Unknown fields are ignored; direction is asc
 * or desc (anything else is asc). Defaults to latest() when no
 * allowed sort is given.
 *
 * @package App\Core\Pipeline\Index
 */
class ApplySorting
{
    /**
     * @param  array  $payload  ['request' => Request, 'query' => Builder, 'model' => Model]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        $request = $payload['request'];
        $query   = &$payload['query'];
        $model   = $payload['model'];

        $sort = $request->get('sort', []);

        # Support string shorthand: ?sort=name&direction=asc
        if (is_string($sort)) {
            $sort = [$sort => $request->get('direction', 'asc')];
        }

        $sortable             = $model->sortableFields       ?? $model->searchableFields ?? [];
        $translatedAttributes = $model->translatedAttributes ?? [];
        $sorted               = false;

        foreach (is_array($sort) ? $sort : [] as $field => $direction) {
            if (! is_string($field) || ! in_array($field, $sortable, true)) {
                continue;
            }

            $direction = is_string($direction) && strtolower($direction) === 'desc' ? 'desc' : 'asc';

            if (in_array($field, $translatedAttributes, true)) {
                $this->sortByTranslation($query, $model, $field, $direction);
            } else {
                $query->orderBy($field, $direction);
            }

            $sorted = true;
        }

        # Default order when no allowed sort was given
        if (! $sorted) {
            $query->latest();
        }

        return $next($payload);
    }

    # ── Internal ──────────────────────────────────────────────────────────────

    /**
     * Sort by a translated field using a correlated subquery.
     *
     * @param  mixed  $query  The query builder
     * @param  mixed  $model  The model instance
     * @param  string  $field  The translated field name
     * @param  string  $direction  Sort direction
     * @return void
     */
    private function sortByTranslation(mixed $query, mixed $model, string $field, string $direction): void
    {
        $locale           = app()->getLocale();
        $baseTableName    = Str::singular($model->getTable());
        $translationTable = $baseTableName.'_translations';
        $foreignKey       = $baseTableName.'_id';

        $subQuery = "(SELECT `{$field}` FROM `{$translationTable}` WHERE `{$translationTable}`.`locale` = ? AND `{$translationTable}`.`{$foreignKey}` = `{$model->getTable()}`.`id` LIMIT 1)";

        $query->orderByRaw("{$subQuery} {$direction}", [$locale]);
    }
}
