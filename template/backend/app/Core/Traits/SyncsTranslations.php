<?php

declare(strict_types=1);

namespace App\Core\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Handles translatable models in the CRUD pipeline.
 *
 * Translatable's fill() automatically detects locale keys (en, ar) and
 * syncs translations. This trait only strips the media key from fillable
 * data — translations are handled natively by the package.
 *
 * Request format:
 * {
 *   "is_active": true,
 *   "en": {"question": "What?", "answer": "This."},
 *   "ar": {"question": "ما؟", "answer": "هذا."}
 * }
 *
 * @package App\Core\Traits
 */
trait SyncsTranslations
{
    /**
     * Strip only media from fillable — locale keys are handled by Translatable's fill().
     */
    public function beforeSave(Request $request, Model $model): mixed
    {
        return $request->safe()->except(['media']);
    }
}
