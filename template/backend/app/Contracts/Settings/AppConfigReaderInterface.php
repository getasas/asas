<?php

declare(strict_types=1);

namespace App\Contracts\Settings;

use App\Infrastructure\Settings\NullAppConfigReader;

/**
 * Read access to the admin-editable app settings (grouped key => value pairs).
 *
 * The core reads settings only through this contract (the bootstrap payload does). The optional settings
 * module binds the database-backed reader; without it the core binds NullAppConfigReader.
 *
 * @see NullAppConfigReader
 */
interface AppConfigReaderInterface
{
    /**
     * All values of one group as a key => value map (empty when the group or the module is absent).
     *
     * @return array<string, mixed>
     */
    public function group(string $group): array;
}
