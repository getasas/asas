<?php

declare(strict_types=1);

namespace Modules\Favorites\Exceptions;

use App\Core\Exceptions\DomainException;

/** Every refusal of the favorites module: a machine code, a message and the HTTP status. */
final class FavoriteException extends DomainException
{
    public static function itemNotFound(): self
    {
        return new self('FAVORITE_ITEM_NOT_FOUND', __('This item was not found.'), 404);
    }
}
