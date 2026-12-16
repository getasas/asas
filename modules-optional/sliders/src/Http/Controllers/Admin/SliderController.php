<?php

declare(strict_types=1);

namespace Modules\Sliders\Http\Controllers\Admin;

use App\Core\Controller\BaseCRUDController;
use Modules\Sliders\Http\Requests\SliderRequest;
use Modules\Sliders\Http\Resources\SliderDetailsResource;
use Modules\Sliders\Http\Resources\SliderResource;
use Modules\Sliders\Models\Slider;
use Modules\Sliders\Services\SliderService;

/**
 * Admin slider management — config-driven.
 */
class SliderController extends BaseCRUDController
{
    public function __construct(SliderService $service)
    {
        parent::__construct([
            'service'       => $service,
            'model'         => Slider::class,
            'with'          => [],
            'load'          => [],
            'storeRequest'  => SliderRequest::class,
            'updateRequest' => SliderRequest::class,
            'indexResource' => SliderResource::class,
            'showResource'  => SliderDetailsResource::class,
        ]);
    }
}
