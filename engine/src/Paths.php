<?php

declare(strict_types=1);

namespace Kit;

/** Where the kit's own folders are. The engine lives in <kit>/engine, so the kit root is two levels above src/. */
final class Paths
{
    public static function kitRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function modulesOptional(?string $root = null): string
    {
        return ($root ?? self::kitRoot()).DIRECTORY_SEPARATOR.'modules-optional';
    }

    public static function pieces(?string $root = null): string
    {
        return ($root ?? self::kitRoot()).DIRECTORY_SEPARATOR.'pieces';
    }

    public static function profiles(?string $root = null): string
    {
        return ($root ?? self::kitRoot()).DIRECTORY_SEPARATOR.'profiles';
    }

    /** Country codes the kit has data for: one file each in template/backend/config/countries (only sa ships). */
    public static function countries(?string $root = null): array
    {
        $dir = ($root ?? self::kitRoot()).'/template/backend/config/countries';
        $codes = [];
        foreach (glob($dir.'/*.php') ?: [] as $file) {
            $codes[] = pathinfo($file, PATHINFO_FILENAME);
        }

        return Support\Ps::sort($codes);
    }
}
