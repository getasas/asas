<?php

declare(strict_types=1);

namespace Modules\Sliders\Support;

use Closure;

/**
 * Which providers' banners may be shown. The providers link sets it; without it (or with the option off) every
 * provider banner stays hidden.
 */
final class BannerOwners
{
    private static ?Closure $visible = null;

    /** @param  Closure(list<int>): list<int>  $visible  of these provider ids, the ones customers may see */
    public static function using(Closure $visible): void
    {
        self::$visible = $visible;
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function visible(array $ids): array
    {
        if ($ids === [] || self::$visible === null || config('sliders.provider_banners') !== 'on') {
            return [];
        }

        return (self::$visible)($ids);
    }
}
