<?php

declare(strict_types=1);

namespace Modules\Contact;

use App\Support\Modules\ModuleServiceProvider;

class ContactServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'contact';
    }
}
