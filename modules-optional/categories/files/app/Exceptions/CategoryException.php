<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Core\Exceptions\DomainException;

/** Every refusal of the categories module: a machine code, a message and the HTTP status. */
final class CategoryException extends DomainException
{
    public static function inUse(): self
    {
        return new self('CATEGORY_IN_USE', __('This item is in use and cannot be deleted. Turn it off instead.'), 422);
    }

    public static function hasChildren(): self
    {
        return new self('CATEGORY_HAS_CHILDREN', __('This item has sub-items and cannot be deleted. Turn it off instead, or delete them first.'), 422);
    }

    public static function unregistered(): self
    {
        return new self('CATEGORY_USAGE_UNKNOWN', __('Nothing confirms that this item is unused, so it cannot be deleted. Turn it off instead.'), 422);
    }

    public static function unknownKind(): self
    {
        return new self('CATEGORY_UNKNOWN_KIND', __('This list does not exist.'), 404);
    }
}
