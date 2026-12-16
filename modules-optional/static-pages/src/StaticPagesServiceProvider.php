<?php

declare(strict_types=1);

namespace Modules\StaticPages;

use App\Support\Modules\ModuleServiceProvider;

class StaticPagesServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'static-pages';
    }
}
