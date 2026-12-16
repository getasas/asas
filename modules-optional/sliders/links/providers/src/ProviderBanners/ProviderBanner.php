<?php

declare(strict_types=1);

namespace Modules\Sliders\ProviderBanners;

use Modules\Approvals\Concerns\RequiresApproval;
use Modules\Approvals\Contracts\Approvable;
use Modules\Approvals\Contracts\PresentsApproval;
use Modules\Media\Models\Media;
use Modules\Sliders\Models\Slider;

/**
 * The same row as a Slider, approvable: a new banner waits with `status`, a change to a live one waits as proposed
 * values while the live banner stays up. A proposed image is the media hash, held in `pending_image`.
 */
class ProviderBanner extends Slider implements Approvable, PresentsApproval
{
    use RequiresApproval;

    public const FIELDS = ['title', 'subtitle', 'image', 'target_type', 'target_id', 'starts_at', 'ends_at'];

    public function approvableFields(): array
    {
        return [...self::FIELDS, 'status'];
    }

    /** @param  array<string, mixed>  $values */
    public function applyApproved(array $values): void
    {
        // Setting `image` to the held hash moves it from pending_image to image and drops the old one.
        $this->forceFill($values + ['reject_reason' => null])->save();
    }

    public function presentApprovalValue(string $field, mixed $value): mixed
    {
        if ($field === 'image' && is_string($value)) {
            return Media::query()->where('hash', $value)->first()?->url() ?? $value;
        }

        return $value;
    }
}
