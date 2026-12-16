<?php

declare(strict_types=1);

namespace Modules\Sliders\Links;

use Illuminate\Contracts\Foundation\Application;
use Modules\Offers\Models\Offer;
use Modules\Sliders\Targets\BannerTarget;
use Modules\Sliders\Targets\BannerTargets;

/**
 * Link sliders + offers (owned by sliders, copied in when both are installed): a banner can open an offer. It shows
 * only while the offer is live and its provider is active.
 */
final class OffersBannerLink implements BannerTarget
{
    public static function boot(Application $app): void
    {
        BannerTargets::register(new self);
    }

    public function alias(): string
    {
        return 'offer';
    }

    public function exists(int $id): bool
    {
        return Offer::query()->whereKey($id)->exists();
    }

    public function visible(array $ids): array
    {
        return Offer::query()->live(now())->whereIn('id', $ids)
            ->whereHas('provider', fn ($q) => $q->where('status', 'active'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function ownedBy(int $id, int $providerId): bool
    {
        return Offer::query()->whereKey($id)->where('provider_id', $providerId)->exists();
    }
}
