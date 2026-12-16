<?php

namespace App\Models;

use App\Core\Traits\HidesTranslationsRelation;
use App\Traits\SearchAndFilterAbilities;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Media\Traits\HasMedia;

class Category extends Model implements TranslatableContract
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

    protected array $media_keys = [
        'image' => [
            'multiple'    => false,
            'max_width'   => 800,
            'max_height'  => 800,
            'max_size_kb' => 2048,
            'extensions'  => ['jpg', 'jpeg', 'png', 'webp'],
            'placeholder' => 'https://ui-avatars.com/api/?name=C&background=fef3c7&color=d97706&size=200',
        ],
    ];

    public array $translatedAttributes = ['name', 'description'];

    public array $searchableFields = [
        'kind',
        'parent_id',
        'is_active',
        'sort_order',
        'created_at',
        'name',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'is_active'   => 'boolean',
            'sort_order'  => 'integer',
            'parent_info' => 'array',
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
    public function scopeActive($query): void
    {
        $query->where('is_active', true);
    }

    public function scopeOrdered($query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeOfKind($query, string $kind): void
    {
        $query->where('kind', $kind);
    }

    # ## Relations ###
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }
}
