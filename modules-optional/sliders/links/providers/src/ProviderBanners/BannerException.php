<?php

declare(strict_types=1);

namespace Modules\Sliders\ProviderBanners;

use App\Core\Exceptions\DomainException;

/** A refusal about a provider's banner: a machine code, a message and the HTTP status. */
final class BannerException extends DomainException
{
    public static function tooManyWaiting(int $cap): self
    {
        return new self('BANNER_TOO_MANY_WAITING', __('At most :max banners can wait for approval at once.', ['max' => $cap]), 409);
    }
}
