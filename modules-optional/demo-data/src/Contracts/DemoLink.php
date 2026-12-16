<?php

declare(strict_types=1);

namespace Modules\DemoData\Contracts;

use Modules\DemoData\DemoContext;

/**
 * One module's demo rows. A link lives in links/<module>/src/Links/ and is copied in only when that module is
 * installed; Demo::LINKS lists every link in run order (later links use what earlier ones put in the context).
 *
 * A link creates rows through the module's own services where it has them, marks every row it creates (and the rows
 * those services create without a foreign key back to a marked row) with $demo->mark(), and respects the module's options.
 */
interface DemoLink
{
    /** The module name, as in module.json (written next to each marked row). */
    public function name(): string;

    public function run(DemoContext $demo): void;
}
