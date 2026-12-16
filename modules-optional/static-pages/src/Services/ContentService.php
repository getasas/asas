<?php

declare(strict_types=1);

namespace Modules\StaticPages\Services;

use App\Contracts\Cache\SmartCacheInterface;
use Illuminate\Http\JsonResponse;
use Modules\StaticPages\Models\FAQ;
use Modules\StaticPages\Models\StaticPage;

/**
 * Public content service: FAQs and static pages.
 *
 * Locale-aware and cached through SmartCacheInterface. Only active items are returned.
 */
class ContentService
{
    public function __construct(
        private readonly SmartCacheInterface $cache,
    ) {}

    /**
     * Get FAQs (active only, sorted, cached).
     */
    public function faqs(): JsonResponse
    {
        $locale = app()->getLocale();

        $data = $this->cache->remember("faqs:{$locale}", ['faqs'], fn () => FAQ::query()
            ->with('translations')
            ->where('is_active', true)
            ->latest()
            ->get(),
            ttl: 3600
        );

        return json($data, __('FAQs retrieved successfully'));
    }

    /**
     * Get a static page by type (active only, cached).
     */
    public function page(string $type): JsonResponse
    {
        $locale = app()->getLocale();

        $page = $this->cache->remember("page:{$type}:{$locale}", ['static_pages'], fn () => StaticPage::query()
            ->with('translations')
            ->where('type', $type)
            ->where('is_active', true)
            ->firstOrFail(),
            ttl: 3600
        );

        return json($page, __('Page retrieved successfully'));
    }
}
