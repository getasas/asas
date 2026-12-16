<?php

declare(strict_types=1);

namespace Modules\Exports\Links;

use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Models\User;
use Modules\Exports\Support\AdminListExport;
use Modules\Exports\Support\Column;

/**
 * Link exports + identity (owned by exports): the admin users list, with that list's own filters
 * (search, is_active, user_type, from, to).
 */
final class UsersExport extends AdminListExport
{
    public function key(): string
    {
        return 'users';
    }

    public function title(): string
    {
        return __('Users');
    }

    public function permission(): string
    {
        return 'admin.users.index';
    }

    public function rules(): array
    {
        return [
            'search'    => ['sometimes', 'nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'user_type' => ['sometimes', 'in:super_admin,supervisor,client,guest'],
            'from'      => ['sometimes', 'date_format:Y-m-d'],
            'to'        => ['sometimes', 'date_format:Y-m-d'],
        ];
    }

    public function attributes(): array
    {
        return [
            'search'    => __('Search'),
            'is_active' => __('Active'),
            'user_type' => __('Account type'),
            'from'      => __('From date'),
            'to'        => __('To date'),
        ];
    }

    public function columns(): array
    {
        return [
            Column::number(__('Number'), fn (array $user) => $user['id']),
            Column::text(__('Name'), fn (array $user) => $user['full_name']),
            Column::text(__('Email'), fn (array $user) => $user['email']),
            Column::text(__('Phone code'), fn (array $user) => $user['phone_code']),
            Column::text(__('Phone'), fn (array $user) => $user['phone']),
            Column::text(__('Account type'), fn (array $user) => match ($user['user_type']) {
                // The list answers the enum's English label.
                'Super Admin' => __('Super admin'),
                'Supervisor'  => __('Supervisor'),
                'Client'      => __('Client'),
                'Guest'       => __('Guest'),
                default       => $user['user_type'],
            }),
            Column::text(__('Active'), fn (array $user) => $user['is_active'] ? __('Yes') : __('No')),
            Column::text(__('Blocked'), fn (array $user) => $user['is_ban'] ? __('Yes') : __('No')),
            Column::dateTime(__('Registered at'), fn (array $user) => $user['created_at']),
        ];
    }

    protected function action(): array
    {
        return [UserController::class, 'index'];
    }

    /** The list answers a resource collection: the rows are under `data`. */
    protected function itemsPath(): string
    {
        return 'data';
    }

    /** The list is ordered by created_at alone, which ties. */
    protected function tieBreakModel(): ?string
    {
        return User::class;
    }
}
