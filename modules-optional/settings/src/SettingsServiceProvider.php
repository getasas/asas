<?php

declare(strict_types=1);

namespace Modules\Settings;

use App\Contracts\Settings\AppConfigReaderInterface;
use App\Support\Modules\ModuleServiceProvider;
use Modules\Settings\Services\AppConfigReader;

class SettingsServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'settings';
    }

    public function register(): void
    {
        parent::register();

        # The core binds a no-op reader with bindIf(); this real one wins in either provider order.
        $this->app->bind(AppConfigReaderInterface::class, AppConfigReader::class);
    }
}
