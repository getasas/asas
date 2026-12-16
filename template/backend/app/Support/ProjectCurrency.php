<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * The one currency of the project, config('project.currency'). Money modules read it from here.
 */
final class ProjectCurrency
{
    public static function code(): string
    {
        return (string) config('project.currency');
    }

    /**
     * Refuses two currency keys in .env with different values (for example WALLET_CURRENCY=SAR and
     * PAYMENTS_CURRENCY=USD): every money module must use the same currency.
     *
     * @throws RuntimeException
     */
    public static function assertConsistent(): void
    {
        $keys = (array) config('project.currency_keys', []);

        if (count(array_unique($keys)) > 1) {
            $list = implode(', ', array_map(fn ($key, $value): string => "{$key}={$value}", array_keys($keys), $keys));

            throw new RuntimeException("Currency keys in .env disagree ({$list}). Keep one: PROJECT_CURRENCY.");
        }
    }
}
