<?php

declare(strict_types=1);

namespace Modules\DemoData\Links;

use Modules\DemoData\Contracts\DemoLink;
use Modules\DemoData\DemoContext;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewAggregate;
use Modules\Reviews\Models\ReviewCriterion;
use Modules\Reviews\Services\ReviewService;
use Modules\Reviews\Support\ReviewSources;

/**
 * demo-data + reviews: the customers review their completed demo bookings through ReviewService, one review has the
 * provider's reply. reviews.criteria=multi rates each criterion (three demo criteria are added when there is none);
 * reviews.moderation=pending leaves the last review waiting and publishes the others as the admin would.
 */
final class ReviewsDemo implements DemoLink
{
    /** booking label => [stars, comment] */
    private const REVIEWS = [
        'completed-1' => [5, 'خدمة ممتازة والتزام بالموعد. / Great service, right on time.'],
        'completed-2' => [4, 'غسيل نظيف لكن تأخروا قليلا. / Clean wash, a little late.'],
        'completed-4' => [3, 'التنظيف جيد والانتظار طويل. / Good cleaning, long wait.'],
        'completed-3' => [5, 'الطبيبة شرحت كل شيء بوضوح. / The dentist explained everything clearly.'],
    ];

    public function __construct(private readonly ReviewService $reviews) {}

    public function name(): string
    {
        return 'reviews';
    }

    public function run(DemoContext $demo): void
    {
        if (ReviewSources::get('booking') === null) {
            $demo->note('No reviews: bookings are not a review source here.');

            return;
        }

        $multi    = config('reviews.criteria') === 'multi';
        $criteria = $multi ? $this->criteria($demo) : [];
        $made     = [];
        $last     = array_key_last(self::REVIEWS);

        foreach (self::REVIEWS as $label => [$stars, $comment]) {
            $booking = $demo->bookings[$label] ?? null;

            if ($booking === null || $booking->completed_at === null) {
                continue;
            }

            $input = ['source_type' => 'booking', 'source_id' => $booking->getKey(), 'comment' => $comment]
                + ($multi ? ['scores' => array_fill_keys($criteria, $stars)] : ['stars' => $stars]);

            $review = $this->reviews->create($booking->customer()->firstOrFail(), $input);
            $demo->mark($review);

            if ($review->status === Review::PENDING && $label !== $last) {
                $review = $this->reviews->approve($review);
            }

            if ($label === 'completed-4' && $review->status === Review::PUBLISHED) {
                $review = $this->reviews->reply($review, 'شكرا لملاحظتك، أضفنا طبيبا ثانيا لتقليل الانتظار. / Thank you, we added a second dentist to cut the wait.');
            }

            $made[] = $review->status;
        }

        foreach (ReviewAggregate::query()->where('reviewable_type', 'provider')->whereIn('reviewable_id', array_map(fn ($p) => $p->getKey(), $demo->providers))->get() as $aggregate) {
            $demo->mark($aggregate);
        }

        $counts = array_count_values($made);
        $demo->note(count($made).' reviews of completed bookings ('.implode(', ', array_map(fn ($s, $n) => "{$n} {$s}", array_keys($counts), $counts)).'), one with the provider\'s reply'.($multi ? ', rated per criterion' : '').'.');
    }

    /** @return list<string> the active criterion keys (three demo ones when there is none) */
    private function criteria(DemoContext $demo): array
    {
        if (! ReviewCriterion::query()->where('is_active', true)->exists()) {
            foreach ([['quality', 'جودة الخدمة', 'Quality'], ['punctuality', 'الالتزام بالموعد', 'Punctuality'], ['value', 'القيمة مقابل السعر', 'Value for money']] as $i => [$key, $ar, $en]) {
                $criterion = new ReviewCriterion;
                $criterion->forceFill(['key' => $key, 'name_ar' => $ar, 'name_en' => $en, 'sort_order' => $i + 1, 'is_active' => true])->save();
                $demo->mark($criterion);
            }
        }

        return ReviewCriterion::query()->where('is_active', true)->orderBy('sort_order')->pluck('key')->all();
    }
}
