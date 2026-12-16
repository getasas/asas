<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Core\Controller\BaseCRUDController;
use App\Http\Requests\Admin\Supervisor\SupervisorRequest;
use App\Http\Resources\Admin\Supervisor\SupervisorDetailsResource;
use App\Http\Resources\Admin\Supervisor\SupervisorResource;
use App\Models\User;
use App\Services\Admin\SupervisorService;

/**
 * Admin supervisor management — config-driven.
 */
class SupervisorController extends BaseCRUDController
{
    public function __construct(SupervisorService $service)
    {
        parent::__construct([
            'service'       => $service,
            'model'         => User::class,
            'with'          => ['role.translations'],
            'load'          => ['role.translations', 'role.permissions'],
            'storeRequest'  => SupervisorRequest::class,
            'updateRequest' => SupervisorRequest::class,
            'indexResource' => SupervisorResource::class,
            'showResource'  => SupervisorDetailsResource::class,
        ]);
    }
}
