<?php

declare(strict_types=1);

namespace Modules\Sliders\Support;

use Illuminate\Validation\Validator;
use Modules\Sliders\Models\Slider;
use Modules\Sliders\Targets\BannerTargets;

/** The checks that need the request and the stored banner together (an update may send only one of a pair). */
final class BannerRules
{
    public static function check(Validator $validator, ?Slider $banner, ?int $providerId = null): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $data = $validator->getData();
        $value = static fn (string $key): mixed => array_key_exists($key, $data) ? $data[$key] : $banner?->getRawOriginal($key);

        $starts = Slider::storedDate($value('starts_at'));
        $ends = Slider::storedDate($value('ends_at'));

        if ($starts !== null && $ends !== null && $ends < $starts) {
            $validator->errors()->add('ends_at', __('The end must not be before the start.'));
        }

        $type = $value('target_type');
        $id = $value('target_id');

        if (($type === null || $type === '') !== ($id === null || $id === '')) {
            $validator->errors()->add('target_type', __('A target needs both its type and its id.'));

            return;
        }

        if ($type === null || $type === '') {
            return;
        }

        if (! empty($value('link'))) {
            $validator->errors()->add('target_type', __('A banner opens a link or an app record, not both.'));
        }

        // Only a target sent now is looked up: an old one that disappeared does not block other edits.
        if (! array_key_exists('target_type', $data) && ! array_key_exists('target_id', $data)) {
            return;
        }

        $target = BannerTargets::get((string) $type);

        if ($target === null || ! $target->exists((int) $id) || ($providerId !== null && ! $target->ownedBy((int) $id, $providerId))) {
            $validator->errors()->add('target_id', __('The target was not found.'));
        }
    }
}
