<?php

declare(strict_types=1);

namespace Modules\Sliders;

use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;
use Modules\Media\Models\Media;
use Modules\Sliders\Links\OffersBannerLink;
use Modules\Sliders\Links\ProviderBannersLink;
use Modules\Sliders\Models\Slider;

class SlidersServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'sliders';
    }

    public function boot(): void
    {
        $this->assertOptions();

        parent::boot();

        // Each module registers its own morph aliases (docs/MODULE-CONVENTIONS.md).
        Relation::morphMap(['slider' => Slider::class]);

        // A replaced or removed banner image changes the public list without touching the sliders table.
        $imageChanged = static function (Media $media): void {
            if ($media->model_type === 'slider') {
                Slider::forgetPublicList();
            }
        };
        Media::saved($imageChanged);
        Media::deleted($imageChanged);

        // The links of other modules ship their classes into this module; each is booted when it is there.
        foreach ([ProviderBannersLink::class, OffersBannerLink::class] as $link) {
            if (class_exists($link)) {
                $link::boot($this->app);
            }
        }
    }

    private function assertOptions(): void
    {
        $value = (string) config('sliders.provider_banners');

        if (! in_array($value, ['off', 'on'], true)) {
            throw new InvalidArgumentException("SLIDERS_PROVIDER_BANNERS must be one of off, on (got [{$value}]).");
        }
    }
}
