<?php

declare(strict_types=1);

namespace Modules\Devices;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\UserRelations;
use Modules\Devices\Console\PruneDevicesCommand;
use Modules\Devices\Models\Device;

class DevicesServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'devices';
    }

    public function boot(): void
    {
        parent::boot();

        UserRelations::add('devices', fn (User $user) => $user->hasMany(Device::class));

        // Account deletion: the user's push tokens go with the account.
        AccountEraser::add('devices', fn (User $user) => Device::query()->where('user_id', $user->id)->delete());
    }

    protected function moduleCommands(): array
    {
        return [PruneDevicesCommand::class];
    }
}
