<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Core\Controller\BaseCRUDController;
use App\Http\Requests\Admin\UserType\UserTypeAccountRequest;
use App\Http\Resources\Admin\Supervisor\SupervisorDetailsResource;
use App\Http\Resources\Admin\Supervisor\SupervisorResource;
use App\Models\User;
use App\Services\Admin\UserTypeAccountService;

/**
 * Admin management of the extra user types' accounts (identity.user-types), config-driven. The answer has the
 * supervisor's shape; `role` is null for an app type.
 */
class UserTypeAccountController extends BaseCRUDController
{
    public function __construct(UserTypeAccountService $service)
    {
        parent::__construct([
            'service'       => $service,
            'model'         => User::class,
            'with'          => ['role.translations'],
            'load'          => ['role.translations', 'role.permissions'],
            'storeRequest'  => UserTypeAccountRequest::class,
            'updateRequest' => UserTypeAccountRequest::class,
            'indexResource' => SupervisorResource::class,
            'showResource'  => SupervisorDetailsResource::class,
        ]);
    }
}
