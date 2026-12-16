<?php

declare(strict_types=1);

namespace Modules\Sliders\ProviderBanners;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Providers\Models\Provider;

/** A provider's banners (option provider-banners): thin delegation to ProviderBannerService. */
class ProviderBannerController
{
    public function __construct(private readonly ProviderBannerService $service) {}

    public function index(Request $request): JsonResponse
    {
        $page = ProviderBanner::query()->where('provider_id', $this->provider($request)->getKey())
            ->orderByDesc('id')->paginate((int) config('sliders.per_page', 20));

        return json([
            'items' => $page->getCollection()->map(fn (ProviderBanner $b) => (new ProviderBannerResource($b))->resolve($request))->all(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ], __('Sliders retrieved successfully'));
    }

    public function show(Request $request): JsonResponse
    {
        return json((new ProviderBannerResource($this->banner($request)))->resolve($request), __('Sliders retrieved successfully'));
    }

    public function store(Request $request): JsonResponse
    {
        $provider = $this->provider($request);
        $data = app(ProviderBannerRequest::class)->validated();
        $banner = $this->service->create($provider, $data, $request->user());

        return json((new ProviderBannerResource($banner))->resolve($request), __('The banner was sent for approval.'), headerStatus: 201);
    }

    public function update(Request $request): JsonResponse
    {
        $provider = $this->provider($request);
        $form = app(ProviderBannerRequest::class);
        $banner = $this->service->update($provider, $form->banner(), $form->validated(), $request->user());
        $message = $banner->pendingApproval()->exists() ? __('The change was sent for approval.') : __('Data saved successfully');

        return json((new ProviderBannerResource($banner))->resolve($request), $message);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->service->delete($this->banner($request));

        return json(null, __('Data removed successfully'));
    }

    /** The provider of the URL; 404 while the option is off, so the feature does not exist. */
    private function provider(Request $request): Provider
    {
        abort_unless(config('sliders.provider_banners') === 'on', 404);

        return $request->attributes->get('provider');
    }

    private function banner(Request $request): ProviderBanner
    {
        return ProviderBanner::query()->where('provider_id', $this->provider($request)->getKey())->findOrFail($request->route('banner'));
    }
}
