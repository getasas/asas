<?php

declare(strict_types=1);

namespace App\Core\Traits;

/**
 * Hides the raw `translations` relation from model serialization.
 *
 * When using astrotomic/laravel-translatable, eager-loading `translations`
 * causes both the flat translated fields AND the raw relation to appear
 * in toArray()/JSON responses. This trait hides the raw relation so only
 * the current-locale fields are returned in list/save responses.
 *
 * For admin detail endpoints that need all locales, call
 * $model->makeVisible('translations') or use getTranslatedData().
 */
trait HidesTranslationsRelation
{
    /**
     * Initialize the trait — add translations to hidden array.
     */
    public function initializeHidesTranslationsRelation(): void
    {
        $this->hidden = array_merge($this->hidden, ['translations']);
    }
}
