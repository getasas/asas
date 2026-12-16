<?php

namespace Modules\StaticPages\Models;

use App\Core\Traits\HidesTranslationsRelation;
use App\Traits\SearchAndFilterAbilities;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Media\Traits\HasMedia;
use Modules\StaticPages\Enums\StaticPageType;

class StaticPage extends Model
{
    use HasMedia {
        HasMedia::setAttribute as setMediaAttribute;
        HasMedia::getAttribute as getMediaAttribute;
    }
    use HidesTranslationsRelation, SearchAndFilterAbilities;
    use Translatable {
        Translatable::setAttribute as setTranslatableAttribute;
        Translatable::getAttribute as getTranslatableAttribute;
    }

    protected $guarded = [];

    public array $media_keys = [
        'image' => [
            'multiple'    => false,
            'max_width'   => 1200,
            'max_height'  => 630,
            'max_size_kb' => 3072,
            'extensions'  => ['jpg', 'jpeg', 'png', 'webp'],
            'placeholder' => 'https://ui-avatars.com/api/?name=P&background=e0e7ff&color=4f46e5&size=200',
        ],
    ];

    public array $translatedAttributes = [
        'title',
        'content',
    ];

    public array $searchableFields = [
        'is_active',
        'type',
        'title',
        'content',
        'created_at',
    ];

    public function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'type'      => StaticPageType::class,
        ];
    }

    public function setAttribute($key, $value)
    {
        if (method_exists($this, 'isMediaKey') && $this->isMediaKey($key)) {
            return $this->setMediaAttribute($key, $value);
        }

        return $this->setTranslatableAttribute($key, $value);
    }

    public function getAttribute($key)
    {
        if (method_exists($this, 'isMediaKey') && $this->isMediaKey($key)) {
            return $this->getMediaAttribute($key);
        }

        return $this->getTranslatableAttribute($key);
    }

    # ## Scopes ###
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeType($query, $type)
    {
        return $query->where('type', $type);
    }
}
