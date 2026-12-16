<?php

namespace Modules\StaticPages\Models;

use App\Core\Traits\HidesTranslationsRelation;
use App\Traits\SearchAndFilterAbilities;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Modules\StaticPages\Enums\FAQType;

class FAQ extends Model implements TranslatableContract
{
    use HidesTranslationsRelation, SearchAndFilterAbilities, Translatable;

    protected $guarded = [];

    public array $translatedAttributes = ['question', 'answer'];

    public array $searchableFields = [
        'is_active',
        'type',
        'created_at',
        'question',
        'answer',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'type'      => FAQType::class,
        ];
    }

    # ## Scopes ###
    public function scopeActive($query): void
    {
        $query->where('is_active', true);
    }

    public function scopeType($query, FAQType|int|null $type): void
    {
        $typeValue = $type instanceof FAQType ? $type->value : $type;
        $query->where('type', $typeValue);
    }
}
