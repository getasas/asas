<?php

declare(strict_types=1);

namespace Modules\Sliders\Services;

use App\Contracts\Cache\SmartCacheInterface;
use Illuminate\Http\JsonResponse;
use Modules\Sliders\Models\Slider;
use Modules\Sliders\Support\BannerOwners;
use Modules\Sliders\Support\Viewer;
use Modules\Sliders\Targets\BannerTargets;

/**
 * Public banner listing.
 *
 * The cache holds every enabled, approved, not ended banner. What depends on the moment or on who asks (start and
 * end, audience, placement, whether the target and the provider can be shown) is decided on every request, so a
 * cached list never shows an expired or hidden banner.
 */
class SliderQueryService
{
    public function __construct(
        private readonly SmartCacheInterface $cache,
    ) {}

    public function sliders(string $placement, ?int $providerId = null): JsonResponse
    {
        $rows = $this->cache->remember('sliders:public', ['sliders'], fn () => $this->rows(), ttl: 1800);
        $now = now()->getTimestamp();
        $client = Viewer::isClient();

        $rows = array_values(array_filter($rows, fn (array $r): bool => $r['placement'] === $placement
            && ($providerId === null || (int) $r['provider_id'] === $providerId)
            && ($r['from'] === null || $r['from'] <= $now)
            && ($r['until'] === null || $r['until'] >= $now)
            && match ($r['audience']) {
                Slider::CLIENTS => $client,
                Slider::GUESTS => ! $client,
                default => true,
            }));

        $rows = $this->withVisibleOwners($rows);
        $rows = $this->withVisibleTargets($rows);

        $data = array_map(static fn (array $r): array => array_diff_key($r, ['from' => 1, 'until' => 1]), $rows);

        return json($data, __('Sliders retrieved successfully'))->header('Cache-Control', 'private, no-cache');
    }

    /** Platform banners first, then providers'; inside each by sort order, newest first. @return list<array<string, mixed>> */
    private function rows(): array
    {
        return Slider::query()
            ->where('is_active', true)
            ->where('status', Slider::ACTIVE)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderByRaw('case when provider_id is null then 0 else 1 end')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Slider $s): array => [
                'id' => $s->id,
                'title' => $s->title,
                'subtitle' => $s->subtitle,
                'link' => $s->link,
                'image' => $s->image,
                'sort_order' => $s->sort_order,
                'is_active' => true,
                'placement' => $s->placement,
                'audience' => $s->audience,
                'starts_at' => $s->starts_at?->toIso8601String(),
                'ends_at' => $s->ends_at?->toIso8601String(),
                'provider_id' => $s->provider_id,
                'target' => $s->target_type === null ? null : ['type' => $s->target_type, 'id' => $s->target_id],
                'created_at' => $s->created_at?->toJSON(),
                'updated_at' => $s->updated_at?->toJSON(),
                'from' => $s->starts_at?->getTimestamp(),
                'until' => $s->ends_at?->getTimestamp(),
            ])
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withVisibleOwners(array $rows): array
    {
        $ids = array_values(array_unique(array_filter(array_column($rows, 'provider_id'), static fn ($id) => $id !== null)));
        $visible = BannerOwners::visible($ids);

        return array_values(array_filter($rows, static fn (array $r): bool => $r['provider_id'] === null || in_array($r['provider_id'], $visible, false)));
    }

    /**
     * A target that is gone, hidden, or of a module that is not installed hides its banner.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withVisibleTargets(array $rows): array
    {
        $wanted = [];

        foreach ($rows as $row) {
            if ($row['target'] !== null) {
                $wanted[$row['target']['type']][] = $row['target']['id'];
            }
        }

        $visible = [];

        foreach ($wanted as $type => $ids) {
            $visible[$type] = BannerTargets::get($type)?->visible(array_values(array_unique($ids))) ?? [];
        }

        return array_values(array_filter($rows, static fn (array $r): bool => $r['target'] === null || in_array($r['target']['id'], $visible[$r['target']['type']], false)));
    }
}
