<?php

namespace Modules\Geo\Models;

use App\Core\Traits\HidesTranslationsRelation;
use App\Traits\SearchAndFilterAbilities;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Media\Traits\HasMedia;

class Country extends Model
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
        'flag' => [
            'multiple'    => false,
            'max_width'   => 128,
            'max_height'  => 128,
            'max_size_kb' => 512,
            'extensions'  => ['png', 'webp', 'svg'],
            'placeholder' => 'https://ui-avatars.com/api/?name=🏳&background=e5e7eb&color=6b7280&size=128',
        ],
    ];

    public array $translatedAttributes = ['name', 'slug', 'currency', 'nationality'];

    public array $searchableFields = [
        'name',
        'slug',
        'currency',
        'nationality',
        'phone_code',
        'phone_starting_number',
        'short_name',
        'is_active',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active'             => 'boolean',
            'phone_length'          => 'integer',
            'phone_starting_number' => 'integer',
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
        $query->where('is_active', 1);
    }

    public function scopeSearch($query, string $search): void
    {
        $term = '%'.escape_like($search).'%';

        $query->where(function ($q) use ($term) {
            $q->whereRaw("phone_code LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("short_name LIKE ? ESCAPE '!'", [$term])
                ->orWhereHas('translations', function ($translations) use ($term) {
                    $translations->where(function ($t) use ($term) {
                        foreach (['name', 'slug', 'currency', 'nationality'] as $field) {
                            $t->orWhereRaw("{$field} LIKE ? ESCAPE '!'", [$term]);
                        }
                    });
                });
        });
    }

    # ## Relations ###
    # regions, cities, shippingZones and addresses are added by geo-region, geo-city, shipping and the addresses link (see ModelRelations).

}
