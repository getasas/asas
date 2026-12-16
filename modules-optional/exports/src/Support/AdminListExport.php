<?php

declare(strict_types=1);

namespace Modules\Exports\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request as RequestFacade;
use Modules\Exports\Contracts\ExportList;
use Modules\Exports\Exceptions\ExportFailed;

/**
 * For a list that already is an admin list endpoint. The export calls that endpoint's own controller action, as the
 * admin who asked, page by page, and writes what the endpoint answers. No filter is copied, so the file holds the rows
 * the screen shows, and a filter the owner changes changes here too.
 *
 * The action must answer the kit's list envelope with `meta.total` and `meta.last_page`, and each row needs an `id`.
 */
abstract class AdminListExport implements ExportList
{
    /** The page size asked for; an endpoint may cap it lower. */
    private const PER_PAGE = 100;

    /** @return array{0: class-string, 1: string} the controller and its list method, taking the request */
    abstract protected function action(): array;

    /** Dot path of the rows inside the answer's `data`: `items`, or `data` for a resource collection. */
    protected function itemsPath(): string
    {
        return 'items';
    }

    /**
     * The listed model, when the endpoint's own order can tie (two rows created in the same second). The export adds
     * the primary key as the last order, so a row is neither repeated nor skipped between two pages.
     *
     * @return class-string<Model>|null
     */
    protected function tieBreakModel(): ?string
    {
        return null;
    }

    public function count(array $filters, User $actor): int
    {
        return (int) ($this->page($filters, $actor, 1, 1)['meta']['total'] ?? 0);
    }

    public function rows(array $filters, User $actor): iterable
    {
        $seen  = [];
        $total = null;
        $page  = 0;

        do {
            $data = $this->page($filters, $actor, ++$page, self::PER_PAGE);
            $total ??= (int) ($data['meta']['total'] ?? 0);

            foreach (data_get($data, $this->itemsPath(), []) as $row) {
                // A row added while the export runs pushes the others down one page: it is read twice, write it once.
                if (isset($seen[$row['id']])) {
                    continue;
                }

                $seen[$row['id']] = true;

                yield $row;
            }
        } while ($page < (int) ($data['meta']['last_page'] ?? 1));

        // A row removed while the export runs can pull another one over a page edge. Never a silently short file.
        if (count($seen) < $total) {
            throw new ExportFailed('list_changed');
        }
    }

    /**
     * One page of the endpoint. The request, the logged-in user and the tie-break are set for the call only.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed> the envelope's `data`
     */
    private function page(array $filters, User $actor, int $page, int $perPage): array
    {
        $app      = app();
        $original = $app->bound('request') ? $app->make('request') : null;
        $guard    = Auth::guard('api');
        $previous = $guard->hasUser() ? $guard->user() : null;

        $request = Request::create('/', 'GET', $this->queryString($filters) + ['page' => $page, 'per_page' => $perPage]);
        $request->setUserResolver(fn () => $actor);
        $request->headers->set('Accept', 'application/json');

        $this->swap($request);
        $guard->setUser($actor);
        $tieBreak = $this->addTieBreak();

        try {
            [$controller, $method] = $this->action();

            /** @var JsonResponse $response */
            $response = $app->call([$app->make($controller), $method], ['request' => $request]);

            return (array) ($response->getData(true)['data'] ?? []);
        } finally {
            $tieBreak();

            if ($previous !== null) {
                $guard->setUser($previous);
            } else {
                $guard->forgetUser();
            }

            if ($original !== null) {
                $this->swap($original);
            }
        }
    }

    private function swap(Request $request): void
    {
        app()->instance('request', $request);
        RequestFacade::clearResolvedInstance('request');
    }

    /**
     * The filters as a query string would carry them.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function queryString(array $filters): array
    {
        return array_map(
            fn ($value) => is_bool($value) ? ($value ? '1' : '0') : $value,
            array_filter($filters, fn ($value) => $value !== null && $value !== ''),
        );
    }

    /** Orders the listed model by its key after the endpoint's own order. Returns what takes it off again. */
    private function addTieBreak(): \Closure
    {
        $model = $this->tieBreakModel();

        if ($model === null) {
            return static function (): void {};
        }

        $scopes = $model::getAllGlobalScopes();

        $model::addGlobalScope('exports.tie-break', function (Builder $query): void {
            $query->orderBy($query->getModel()->getQualifiedKeyName(), 'desc');
        });

        return static function () use ($model, $scopes): void {
            $model::setAllGlobalScopes($scopes);
        };
    }
}
