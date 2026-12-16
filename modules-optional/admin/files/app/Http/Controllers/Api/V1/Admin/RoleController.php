<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Core\Controller\BaseCRUDController;
use App\Http\Requests\Admin\Role\RoleRequest;
use App\Http\Resources\Admin\Role\RoleDetailsResource;
use App\Http\Resources\Admin\Role\RoleResource;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Admin\RoleService;
use Illuminate\Http\JsonResponse;

/**
 * Admin RBAC role management — config-driven with extra permissions endpoint.
 */
class RoleController extends BaseCRUDController
{
    public function __construct(RoleService $service)
    {
        parent::__construct([
            'service'       => $service,
            'model'         => Role::class,
            'with'          => ['translations', 'permissions.translations'],
            'load'          => ['translations', 'permissions.translations'],
            'storeRequest'  => RoleRequest::class,
            'updateRequest' => RoleRequest::class,
            'indexResource' => RoleResource::class,
            'showResource'  => RoleDetailsResource::class,
        ]);
    }

    # ── Extra Endpoints ───────────────────────────────────────────────────────

    /**
     * List all available permissions (for assignment UI).
     */
    public function permissions(): JsonResponse
    {
        $permissions = Permission::with('translations')
            ->orderBy('resource')
            ->orderBy('action')
            ->get();

        return json($permissions, __('Permissions retrieved'));
    }
}
