<?php

declare(strict_types=1);

namespace Modules\Favorites\Models;

use Illuminate\Database\Eloquent\Model;

/** One saved item of one user: the type's alias and the item's id. */
class Favorite extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'favoritable_type', 'favoritable_id'];

    protected function casts(): array
    {
        return [
            'user_id'        => 'integer',
            'favoritable_id' => 'integer',
            'created_at'     => 'datetime',
        ];
    }
}
