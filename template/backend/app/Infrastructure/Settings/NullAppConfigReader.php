<?php

declare(strict_types=1);

namespace App\Infrastructure\Settings;

use App\Contracts\Settings\AppConfigReaderInterface;

/**
 * Default binding of AppConfigReaderInterface: no settings, every group is empty.
 *
 * The optional settings module replaces it with the database-backed reader, so the bootstrap payload
 * keeps its `ui`, `limits` and `urls` keys (empty) in a project without that module.
 *
 * @see AppConfigReaderInterface
 */
class NullAppConfigReader implements AppConfigReaderInterface
{
    public function group(string $group): array
    {
        return [];
    }
}
