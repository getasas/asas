<?php

declare(strict_types=1);

namespace Modules\DemoData\Links;

use Modules\DemoData\Contracts\DemoLink;
use Modules\DemoData\DemoContext;
use Modules\StaticPages\Enums\FAQType;
use Modules\StaticPages\Enums\StaticPageType;
use Modules\StaticPages\Models\FAQ;
use Modules\StaticPages\Models\StaticPage;

/**
 * demo-data + static-pages: about us and privacy pages and three questions, only for the page types that have no page
 * yet (a real page is never duplicated). The text is a placeholder the client replaces.
 */
final class StaticPagesDemo implements DemoLink
{
    public function name(): string
    {
        return 'static-pages';
    }

    public function run(DemoContext $demo): void
    {
        $pages = [
            StaticPageType::ABOUT_US->value => [
                'ar' => ['title' => 'من نحن', 'content' => 'منصة تجمع العملاء بمقدمي الخدمات الموثوقين في مدن المملكة. هذا نص تجريبي يستبدله العميل بنصه.'],
                'en' => ['title' => 'About us', 'content' => 'A platform that connects customers with trusted service providers across Saudi cities. Demo text: the client replaces it.'],
            ],
            StaticPageType::PRIVACY_POLICY->value => [
                'ar' => ['title' => 'سياسة الخصوصية', 'content' => 'نجمع البيانات اللازمة لتقديم الخدمة فقط ولا نشاركها إلا بموافقتك أو بموجب النظام. نص تجريبي.'],
                'en' => ['title' => 'Privacy policy', 'content' => 'We collect only the data needed to provide the service and share it only with your consent or as the law requires. Demo text.'],
            ],
        ];

        $made = 0;

        foreach ($pages as $type => $text) {
            if (StaticPage::query()->where('type', $type)->exists()) {
                continue;
            }

            $page = StaticPage::query()->create(['is_active' => true, 'type' => $type]);
            $page->translateOrNew('ar')->fill($text['ar']);
            $page->translateOrNew('en')->fill($text['en']);
            $page->save();
            $demo->mark($page);
            $made++;
        }

        $faqs = [
            [['كيف أحجز موعدا؟', 'اختر مقدم الخدمة والخدمة والوقت المتاح ثم أكد الحجز.'], ['How do I book?', 'Pick a provider, a service and a free time, then confirm.']],
            [['هل يمكنني إلغاء الحجز؟', 'نعم، قبل موعده وفق سياسة الإلغاء الظاهرة في الحجز.'], ['Can I cancel a booking?', 'Yes, before it starts, as the cancellation policy shown on the booking allows.']],
            [['كيف أصبح مقدم خدمة؟', 'قدم طلبك من التطبيق وستراجعه الإدارة.'], ['How do I become a provider?', 'Apply in the app and the admin reviews your application.']],
        ];

        if (! FAQ::query()->exists()) {
            foreach ($faqs as [$ar, $en]) {
                $faq = FAQ::query()->create(['is_active' => true, 'type' => FAQType::GENERAL->value]);
                $faq->translateOrNew('ar')->fill(['question' => $ar[0], 'answer' => $ar[1]]);
                $faq->translateOrNew('en')->fill(['question' => $en[0], 'answer' => $en[1]]);
                $faq->save();
                $demo->mark($faq);
            }

            $demo->note("{$made} static pages and ".count($faqs).' questions (placeholder text).');
        } else {
            $demo->note("{$made} static pages (questions already exist, none added).");
        }
    }
}
