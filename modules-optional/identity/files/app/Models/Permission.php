<?php

namespace App\Models;

use App\Core\Traits\HidesTranslationsRelation;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    use HidesTranslationsRelation, Translatable;

    protected $guarded = ['id', 'created_at', 'updated_at'];

    public array $translatedAttributes = ['title'];

    # ## Scopes ###
    public function scopeType($query, $type): void
    {
        $query->where('type', $type);
    }

    # ## Relations ###
    public function roles()
    {
        return $this->belongsToMany(Role::class, 'permission_role')->withTimestamps();
    }
}
