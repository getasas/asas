<?php

declare(strict_types=1);

namespace Modules\Geo;

use App\Support\Modules\ModuleServiceProvider;
use Modules\Geo\Links\AddressLink;

class GeoServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'geo';
    }

    public function boot(): void
    {
        parent::boot();

        # Present only when addresses is installed too (copied from links/addresses by the kit).
        if (class_exists(AddressLink::class)) {
            AddressLink::register();
        }
    }
}
