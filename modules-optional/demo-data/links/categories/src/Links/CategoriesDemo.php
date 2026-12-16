<?php

declare(strict_types=1);

namespace Modules\DemoData\Links;

use App\Models\Category;
use Modules\DemoData\Contracts\DemoLink;
use Modules\DemoData\DemoContext;

/** demo-data + categories: the service categories the demo providers' services belong to (Arabic and English). */
final class CategoriesDemo implements DemoLink
{
    /** key => [sort, ar name, ar description, en name, en description] */
    private const CATEGORIES = [
        'grooming'      => [11, 'الحلاقة والعناية الرجالية', 'قص الشعر وتهذيب اللحية والعناية بالبشرة', "Men's grooming", 'Haircuts, beard trims and skin care'],
        'car-care'      => [12, 'العناية بالسيارات', 'غسيل وتلميع وتنظيف داخلي', 'Car care', 'Wash, polish and interior cleaning'],
        'dental'        => [13, 'طب الأسنان', 'فحص وتنظيف وتبييض الأسنان', 'Dental care', 'Check-ups, cleaning and whitening'],
        'home-cleaning' => [14, 'تنظيف المنازل', 'تنظيف المنازل والمكاتب', 'Home cleaning', 'Home and office cleaning'],
    ];

    public function name(): string
    {
        return 'categories';
    }

    public function run(DemoContext $demo): void
    {
        foreach (self::CATEGORIES as $key => [$sort, $arName, $arDesc, $enName, $enDesc]) {
            $category = Category::query()->create(['is_active' => true, 'sort_order' => $sort, 'parent_id' => null, 'parent_info' => null]);
            $category->translateOrNew('ar')->fill(['name' => $arName, 'description' => $arDesc]);
            $category->translateOrNew('en')->fill(['name' => $enName, 'description' => $enDesc]);
            $category->save();

            $demo->mark($category);
            $demo->categories[$key] = (int) $category->getKey();
        }

        $demo->note(count(self::CATEGORIES).' service categories.');
    }
}
