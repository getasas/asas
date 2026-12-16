<?php

declare(strict_types=1);

namespace Modules\DemoData\Links;

use Modules\DemoData\Contracts\DemoLink;
use Modules\DemoData\DemoContext;
use Modules\Offers\Models\Offer;
use Modules\Offers\Services\OfferService;

/**
 * demo-data + offers: an offer the admin approved (Riyadh, 20% off haircuts) and one still waiting (Jeddah, 25 SAR off
 * the full wash), made through OfferService. With offers.approval=off both are live at once. Made after the demo
 * bookings, so no booking used them: the next real booking does.
 */
final class OffersDemo implements DemoLink
{
    public function __construct(private readonly OfferService $offers) {}

    public function name(): string
    {
        return 'offers';
    }

    public function run(DemoContext $demo): void
    {
        $plans = [
            ['riyadh-barber', 0, true, [
                'name_ar'        => 'خصم 20% على قص الشعر', 'name_en' => '20% off haircuts',
                'description_ar' => 'طوال الشهر على خدمة قص الشعر.', 'description_en' => 'All month on the haircut service.',
                'discount_type'  => Offer::PERCENT, 'percent' => '20', 'max_uses' => 100,
                'starts_at'      => now()->subDay(), 'ends_at' => now()->addDays(30),
            ]],
            ['jeddah-carwash', 1, false, [
                'name_ar'        => 'خصم 25 ريال على الغسيل الكامل', 'name_en' => '25 SAR off the full wash',
                'description_ar' => 'لأول أسبوعين.', 'description_en' => 'For the first two weeks.',
                'discount_type'  => Offer::FIXED, 'amount' => '25', 'max_uses' => null,
                'starts_at'      => now(), 'ends_at' => now()->addDays(14),
            ]],
        ];

        $made = [];

        foreach ($plans as [$providerKey, $serviceIndex, $approve, $data]) {
            $provider = $demo->providers[$providerKey]               ?? null;
            $service  = $demo->services[$providerKey][$serviceIndex] ?? null;

            if ($provider === null || $service === null) {
                continue;
            }

            $offer = $this->offers->create($provider, $data, [(int) $service->getKey()], $demo->users[$providerKey === 'riyadh-barber' ? 'owner1' : 'owner2'] ?? null);
            $demo->mark($offer);

            $request = $offer->pendingApproval()->first();

            if ($request !== null) {
                $demo->mark($request);
            }

            if ($approve && $offer->status === Offer::PENDING) {
                $offer = $this->offers->approve($offer, $demo->admin);
            }

            $made[] = $offer->status;
        }

        $counts = array_count_values($made);
        $demo->note(count($made).' offers: '.implode(', ', array_map(fn ($s, $n) => "{$n} {$s}", array_keys($counts), $counts)).'.');
    }
}
