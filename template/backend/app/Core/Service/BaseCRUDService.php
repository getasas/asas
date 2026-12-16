<?php

declare(strict_types=1);

namespace App\Core\Service;

use App\Core\Pipeline\Delete\AfterDelete;
use App\Core\Pipeline\Delete\BeforeDelete;
use App\Core\Pipeline\Delete\CleanupMedia;
use App\Core\Pipeline\Delete\DeleteModel;
use App\Core\Pipeline\Delete\DetachRelations;
use App\Core\Pipeline\Index\ApplyFilters;
use App\Core\Pipeline\Index\ApplyScopes;
use App\Core\Pipeline\Index\ApplySearch;
use App\Core\Pipeline\Index\ApplySorting;
use App\Core\Pipeline\Save\AfterSave;
use App\Core\Pipeline\Save\AuditChange;
use App\Core\Pipeline\Save\BeforeSave;
use App\Core\Pipeline\Save\DispatchEvents;
use App\Core\Pipeline\Save\FillModel;
use App\Core\Pipeline\Save\HandleMedia;
use App\Core\Pipeline\Save\InvalidateCache;
use App\Core\Pipeline\Save\SaveModel;
use App\Core\Pipeline\Save\SyncRelations;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Unified CRUD service — the single base class for any entity.
 *
 * Combines read + write operations in one lean class. Each new CRUD
 * entity extends this and only declares a constructor + optional hooks.
 * No separate QueryService or CommandService needed for standard CRUD.
 *
 * Pipeline (optimized for speed):
 * - Save:  BeforeSave → FillModel → SaveModel → SyncRelations → HandleMedia → AfterSave
 *          + Async: AuditChange (queued), InvalidateCache (Redis INCR), DispatchEvents (hook)
 * - Delete: BeforeDelete → DetachRelations → CleanupMedia → DeleteModel → AfterDelete
 * - Index:  ApplyScopes → ApplyFilters → ApplySearch → ApplySorting
 *
 * @package App\Core\Service
 *
 * @example
 * class FAQService extends BaseCRUDService
 * {
 *     public function __construct()
 *     {
 *         parent::__construct(new FAQ());
 *     }
 *
 *     public function syncRelations(Request $request, Model $model): void
 *     {
 *         // Handle translations
 *     }
 * }
 */
abstract class BaseCRUDService
{
    # ── Constants ─────────────────────────────────────────────────────────────

    /** @var int Maximum items per page */
    protected int $maxPerPage = 100;

    /** @var int Maximum records for unpaginated requests */
    protected int $maxUnpaginated = 500;

    /** @var int Default items per page */
    protected int $defaultPerPage = 15;

    /** @var list<string> Boolean columns toggle() may flip; anything else is refused */
    protected array $toggleable = [];

    # ── Properties ────────────────────────────────────────────────────────────

    /** @var Model The model this service operates on */
    protected Model $model;

    /** @var Builder Current query builder */
    protected Builder $query;

    # ── Constructor ───────────────────────────────────────────────────────────

    public function __construct(Model $model)
    {
        $this->model = $model;
        $this->query = $this->model->newQuery();
    }

    # ── Read Operations ───────────────────────────────────────────────────────

    /**
     * List resources with filtering, searching, sorting, and pagination.
     *
     * @param  Request  $request  The incoming HTTP request
     * @param  array  $with  Relations to eager-load
     * @param  string  $resource  Resource class FQCN for transformation
     * @return JsonResponse
     */
    public function index(Request $request, array $with, string $resource): JsonResponse
    {
        $this->query = $this->scopedQuery();

        if (! empty($with)) {
            $this->query->with($with);
        }

        # Scopes, filters, search and sorting (whitelisted, see ApplySorting) via the pipeline
        $this->applyIndexPipeline($request);

        # Unpaginated response (explicit opt-out only)
        if ($request->get('paginate') === 'false' || $request->get('paginate') === '0') {
            $result = $this->query->limit($this->maxUnpaginated)->get();

            return json($resource::collection($result), __('Data retrieved successfully'));
        }

        # Paginated response (DEFAULT — always paginated)
        $perPage = $this->resolvePerPage($request);
        $result  = $this->query->paginate($perPage);

        $resource::wrap($this->model->getTable());

        return json($resource::collection($result)->response()->getData(), __('Data retrieved successfully'));
    }

    /**
     * Show a single resource by ID.
     *
     * For translatable models, appends all locale translations to the response
     * so admin can see/edit all languages.
     *
     * @param  int|string  $id  Model primary key
     * @param  array  $load  Relations to eager-load
     * @param  string  $resource  Resource class FQCN
     * @return JsonResponse
     */
    public function show(int|string $id, array $load, string $resource): JsonResponse
    {
        $model = $this->resolveModelOrFail($id);

        if (! empty($load)) {
            $model->load($load);
        }

        # For translatable models, append all-locale data for admin edit forms
        $data = $resource::make($model);

        if (method_exists($model, 'getTranslationsArray') && ! empty($model->translatedAttributes)) {
            $translations = [];
            foreach (config('translatable.locales', []) as $locale) {
                $translation           = $model->translate($locale);
                $translations[$locale] = [];
                foreach ($model->translatedAttributes as $field) {
                    $translations[$locale][$field] = $translation?->$field ?? null;
                }
            }

            # Merge translations into the resource response
            $responseData = $data->resolve();
            $responseData = array_merge($responseData, $translations);

            return json($responseData, __('Data retrieved successfully'));
        }

        return json($data, __('Data retrieved successfully'));
    }

    # ── Write Operations ──────────────────────────────────────────────────────

    /**
     * Create or update a model via the save pipeline.
     *
     * @param  Request  $request  The validated request
     * @param  int|null  $id  Model ID for updates, null for creates
     * @param  Closure|null  $customLogic  Optional closure replacing the default pipeline
     * @param  string|null  $resource  Optional resource class for response
     * @param  array  $load  Relations to load on response model
     * @return JsonResponse
     */
    public function save(Request $request, ?int $id = null, ?Closure $customLogic = null, ?string $resource = null, array $load = []): JsonResponse
    {
        DB::beginTransaction();
        try {
            $this->model = $id
                ? $this->resolveModelOrFail($id)
                : new ($this->model::class);

            if ($customLogic !== null) {
                $customLogic($request, $this->model);
            } else {
                $this->runSavePipeline($request);
            }

            DB::commit();

            # Refresh model to get latest state + load relations
            $this->model->refresh();

            if (! empty($load)) {
                $this->model->load($load);
            }

            # Always return entity data — use resource if provided, raw model otherwise
            $data = $resource ? $resource::make($this->model) : $this->model;

            return json($data, __('Data saved successfully'), headerStatus: $id ? 200 : 201);
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Delete a model via the delete pipeline.
     *
     * @param  int|string  $id  Model primary key
     * @return JsonResponse
     */
    public function destroy(int|string $id): JsonResponse
    {
        $model = $this->resolveModelOrFail($id);

        app(Pipeline::class)
            ->send(['model' => $model, 'service' => $this])
            ->through($this->getDeletePipes())
            ->thenReturn();

        return json(null, __('Data removed successfully'));
    }

    /**
     * Toggle a boolean column on a model.
     *
     * @param  int|string  $id  Model primary key
     * @param  string  $column  Boolean column to toggle
     * @param  string|null  $resource  Optional resource class
     * @return JsonResponse
     *
     * @throws InvalidArgumentException When the column is not in $toggleable
     */
    public function toggle(int|string $id, string $column, ?string $resource = null): JsonResponse
    {
        if (! in_array($column, $this->toggleable, true)) {
            throw new InvalidArgumentException("Column [{$column}] is not toggleable on ".static::class.'; add it to $toggleable.');
        }

        $model            = $this->resolveModelOrFail($id);
        $model->{$column} = ! $model->{$column};
        $model->save();

        $data = $resource ? $resource::make($model) : null;

        return json($data, __('Status updated successfully'));
    }

    # ── Pipeline Configuration ────────────────────────────────────────────────

    /**
     * Get the index pipeline steps.
     *
     * Override to add custom index pipes.
     */
    protected function getIndexPipes(): array
    {
        return [
            ApplyScopes::class,
            ApplyFilters::class,
            ApplySearch::class,
            ApplySorting::class,
        ];
    }

    /**
     * Get the save pipeline steps.
     *
     * Core flow: BeforeSave → FillModel → SaveModel → SyncRelations → HandleMedia → AfterSave
     * Infrastructure: AuditChange (async), InvalidateCache (Redis INCR), DispatchEvents (hook)
     *
     * Override to remove steps for entities that don't need them.
     */
    protected function getSavePipes(): array
    {
        return [
            BeforeSave::class,
            FillModel::class,
            SaveModel::class,
            SyncRelations::class,
            HandleMedia::class,
            AfterSave::class,
            # Infrastructure (lightweight — audit is async, cache is 1 Redis call)
            AuditChange::class,
            InvalidateCache::class,
            DispatchEvents::class,
        ];
    }

    /**
     * Get the delete pipeline steps.
     */
    protected function getDeletePipes(): array
    {
        return [
            BeforeDelete::class,
            DetachRelations::class,
            CleanupMedia::class,
            DeleteModel::class,
            AfterDelete::class,
        ];
    }

    # ── Hooks (Override in Subclasses) ─────────────────────────────────────────

    /** Called before fill — return array to override fillable data */
    public function beforeSave(Request $request, Model $model): mixed
    {
        return null;
    }

    /** Called after model is saved and relations synced */
    public function afterSave(Request $request, Model $model): void {}

    /** Sync pivot/related data after SaveModel */
    public function syncRelations(Request $request, Model $model): void {}

    /** Attach/replace media files after SaveModel */
    public function handleMedia(Request $request, Model $model): void {}

    /** Dispatch domain events after save */
    public function dispatchEvents(Request $request, Model $model): void {}

    /** Pre-check before deletion */
    public function beforeDestroy(Model $model): void {}

    /** Cleanup after deletion */
    public function afterDestroy(Model $model): void {}

    /** Remove related models during deletion */
    public function deleteRelations(Model $model): void {}

    /** Clean up media files during deletion */
    public function cleanupMedia(Model $model): void {}

    # ── Query Helpers (Overridable) ───────────────────────────────────────────

    /**
     * Get the base query with global scopes applied.
     *
     * Override to add tenant scoping, soft-delete filters, etc.
     */
    protected function scopedQuery(): Builder
    {
        return $this->model->newQuery();
    }

    # ── Internal ──────────────────────────────────────────────────────────────

    /**
     * Run the index pipeline (scopes, filters, search, sorting).
     */
    protected function applyIndexPipeline(Request $request): void
    {
        $payload = ['request' => $request, 'query' => &$this->query, 'model' => $this->model];
        app(Pipeline::class)
            ->send($payload)
            ->through($this->getIndexPipes())
            ->thenReturn();
    }

    /**
     * Run the save pipeline with the current model and request.
     */
    protected function runSavePipeline(Request $request): void
    {
        app(Pipeline::class)
            ->send([$request, $this->model, $this])
            ->through($this->getSavePipes())
            ->thenReturn();
    }

    /**
     * Resolve a model by ID or throw 404.
     */
    protected function resolveModelOrFail(int|string $id): Model
    {
        return $this->scopedQuery()->findOrFail($id);
    }

    /**
     * Resolve and clamp per_page value from request.
     */
    private function resolvePerPage(Request $request): int
    {
        $perPage = (int) ($request->get('per_page') ?? $request->get('limit') ?? $this->defaultPerPage);

        return max(1, min($perPage, $this->maxPerPage));
    }
}
