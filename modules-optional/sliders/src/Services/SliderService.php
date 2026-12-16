<?php

declare(strict_types=1);

namespace Modules\Sliders\Services;

use App\Core\Service\BaseCRUDService;
use Modules\Sliders\Models\Slider;

/**
 * Slider CRUD service — no translations, pure CRUD.
 *
 * @package Modules\Sliders\Services
 */
class SliderService extends BaseCRUDService
{
    public function __construct()
    {
        parent::__construct(new Slider);
    }
}
