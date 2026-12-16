<?php

declare(strict_types=1);

namespace App\Core\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Controller;

/**
 * Config-driven base controller for admin CRUD endpoints.
 * Generic CRUD base, part of the shell (not the admin module).
 *
 * Eliminates the need to declare index/show/store/update/destroy in every
 * controller. Child controllers only define a $requirements config array
 * in their constructor — zero method declarations needed.
 *
 *
 * @example
 * class FAQController extends BaseCRUDController
 * {
 *     public function __construct(FAQService $service)
 *     {
 *         parent::__construct([
 *             'service'       => $service,
 *             'model'         => FAQ::class,
 *             'with'          => ['translations'],
 *             'load'          => ['translations'],
 *             'storeRequest'  => StoreFAQRequest::class,
 *             'updateRequest' => UpdateFAQRequest::class,
 *             'indexResource' => FAQResource::class,
 *             'showResource'  => FAQDetailsResource::class,
 *         ]);
 *     }
 * }
 */
abstract class BaseCRUDController extends Controller
{
    # ── Properties ────────────────────────────────────────────────────────────

    /** @var mixed The CRUD service instance */
    protected mixed $service;

    /** @var string The model class FQCN */
    protected string $model;

    /** @var array Relations to eager-load on index */
    protected array $with;

    /** @var array Relations to eager-load on show */
    protected array $load;

    /** @var string Form Request class for store */
    protected string $storeRequest;

    /** @var string Form Request class for update */
    protected string $updateRequest;

    /** @var class-string<JsonResource> Resource class for index listing */
    protected string $indexResource;

    /** @var class-string<JsonResource> Resource class for show details */
    protected string $showResource;

    # ── Constructor ───────────────────────────────────────────────────────────

    /**
     * Initialize the controller with a requirements config array.
     *
     * @param  array  $requirements  Configuration array with keys:
     *                               - service: (required) The CRUD service instance
     *                               - model: (required) The model class FQCN
     *                               - storeRequest: (required) Form Request class for store
     *                               - updateRequest: (required) Form Request class for update
     *                               - with: (optional) Relations to eager-load on index (default: [])
     *                               - load: (optional) Relations to eager-load on show (default: [])
     *                               - indexResource: Resource class for index listing
     *                               - showResource: Resource class for show details
     */
    public function __construct(array $requirements)
    {
        $this->service       = $requirements['service'];
        $this->model         = $requirements['model'];
        $this->with          = $requirements['with'] ?? [];
        $this->load          = $requirements['load'] ?? [];
        $this->storeRequest  = $requirements['storeRequest'];
        $this->updateRequest = $requirements['updateRequest'];
        $this->indexResource = $requirements['indexResource'];
        $this->showResource  = $requirements['showResource'];
    }

    # ── CRUD Methods ──────────────────────────────────────────────────────────

    /**
     * List resources with filtering, searching, sorting, and pagination.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->service->index($request, $this->with, $this->indexResource);
    }

    /**
     * Show a single resource with eager-loaded relations.
     */
    public function show(int|string $id): JsonResponse
    {
        return $this->service->show($id, $this->load, $this->showResource);
    }

    /**
     * Store a new resource after validation.
     */
    public function store(): JsonResponse
    {
        $request = app($this->storeRequest);

        return $this->service->save($request);
    }

    /**
     * Update an existing resource after validation.
     */
    public function update(int|string $id): JsonResponse
    {
        $request   = app($this->updateRequest);
        $numericId = filter_var($id, FILTER_VALIDATE_INT);

        if ($numericId === false || $numericId < 1) {
            abort(404, 'Resource not found.');
        }

        return $this->service->save($request, $numericId);
    }

    /**
     * Delete a resource.
     */
    public function destroy(int|string $id): JsonResponse
    {
        return $this->service->destroy($id);
    }
}
