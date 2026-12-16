<?php

declare(strict_types=1);

namespace Modules\Settings\Services;

use App\Contracts\Settings\AppConfigReaderInterface;
use Modules\Settings\Models\AppConfig;

/**
 * Database-backed settings reader, bound to AppConfigReaderInterface by the settings module.
 */
class AppConfigReader implements AppConfigReaderInterface
{
    public function group(string $group): array
    {
        return AppConfig::query()
            ->where('group', $group)
            ->pluck('value', 'key')
            ->toArray();
    }
}
