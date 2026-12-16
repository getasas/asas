<?php

declare(strict_types=1);

namespace Modules\Sliders\Links;

use App\Support\Modules\RouteGroups;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Modules\Approvals\Events\ApprovalDecided;
use Modules\Providers\Models\Provider;
use Modules\Sliders\Models\Slider;
use Modules\Sliders\ProviderBanners\DecideBanner;
use Modules\Sliders\ProviderBanners\ProviderBanner;
use Modules\Sliders\ProviderBanners\ProviderBannerService;
use Modules\Sliders\Support\BannerOwners;
use Modules\Sliders\Targets\BannerTarget;
use Modules\Sliders\Targets\BannerTargets;

/**
 * Link sliders + providers (owned by sliders, copied in when both are installed). Providers needs approvals, so
 * both are there. A banner can open a provider; with the option `provider-banners` on, a provider also asks for
 * its own banners and an admin approves them in approvals.
 */
final class ProviderBannersLink implements BannerTarget
{
    public static function boot(Application $app): void
    {
        BannerTargets::register(new self);
        BannerOwners::using(fn (array $ids): array => Provider::query()->whereIn('id', $ids)->where('status', Provider::ACTIVE)
            ->pluck('id')->map(fn ($id) => (int) $id)->all());

        // The same alias, now resolving to the approvable subclass: approvals stores and loads `slider`.
        Relation::morphMap(['slider' => ProviderBanner::class]);

        Event::listen(ApprovalDecided::class, DecideBanner::class);

        // A deleted banner leaves no request waiting, whoever deleted it.
        $withdraw = static function (Slider $banner): void {
            app(ProviderBannerService::class)->withdraw($banner);
        };
        Slider::deleting($withdraw);
        ProviderBanner::deleting($withdraw);

        // `banners.manage`: owner has everything; managers get it here. Staff keep `work.*` only.
        $manager = (array) config('providers.abilities.manager', []);

        if (! in_array('banners.manage', $manager, true)) {
            config(['providers.abilities.manager' => [...$manager, 'banners.manage']]);
        }

        // Always loaded; the controller answers 404 while the option is off.
        $auth = RouteGroups::middleware('client');

        if ($auth !== null && ! $app->routesAreCached()) {
            Route::prefix('api/v1/provider/{provider}')
                ->middleware(array_merge(['api', 'set_locale', 'cors'], $auth))
                ->whereNumber('provider')
                ->group(dirname(__DIR__, 2).'/routes/provider.php');
        }
    }

    public function alias(): string
    {
        return 'provider';
    }

    public function exists(int $id): bool
    {
        return Provider::query()->whereKey($id)->exists();
    }

    public function visible(array $ids): array
    {
        return Provider::query()->whereIn('id', $ids)->where('status', Provider::ACTIVE)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function ownedBy(int $id, int $providerId): bool
    {
        return $id === $providerId;
    }
}
