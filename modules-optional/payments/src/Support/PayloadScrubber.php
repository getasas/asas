<?php

declare(strict_types=1);

namespace Modules\Payments\Support;

/**
 * What a gateway payload may keep when it is stored or logged.
 *
 * Removed at any depth, keys matched case-insensitively:
 * - values that authenticate a webhook (`payments.scrub.secret_keys`, exact names), e.g. Moyasar's `secret_token`;
 * - whole personal-data blocks a gateway echoes back (`payments.scrub.personal_blocks`, exact names);
 * - any key that ends in a personal field however the gateway spells it (`payments.scrub.personal_suffixes`,
 *   compared after removing everything but letters and digits): `email`, `CustomerEmail`, `buyer_phone`.
 *
 * strip() removes the key (for what is stored); mask() keeps it as "***" (for a log line, so it shows the field was there).
 * The service reads back only ids, statuses and amounts, none of which is removed.
 */
final class PayloadScrubber
{
    public const MASK = '***';

    /**
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    public static function strip(array $payload): array
    {
        return self::walk($payload, true);
    }

    /**
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    public static function mask(array $payload): array
    {
        return self::walk($payload, false);
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function walk(array $value, bool $strip): array
    {
        $out = [];

        foreach ($value as $key => $inner) {
            if (is_string($key) && self::sensitive($key)) {
                if (! $strip) {
                    $out[$key] = self::MASK;
                }

                continue;
            }

            $out[$key] = is_array($inner) ? self::walk($inner, $strip) : $inner;
        }

        return $out;
    }

    private static function sensitive(string $key): bool
    {
        $lower = strtolower($key);

        foreach (['secret_keys', 'personal_blocks'] as $list) {
            if (in_array($lower, array_map('strtolower', (array) config("payments.scrub.{$list}", [])), true)) {
                return true;
            }
        }

        $squashed = preg_replace('/[^a-z0-9]/', '', $lower) ?? $lower;

        foreach ((array) config('payments.scrub.personal_suffixes', []) as $suffix) {
            if ($suffix !== '' && str_ends_with($squashed, strtolower((string) $suffix))) {
                return true;
            }
        }

        return false;
    }
}
