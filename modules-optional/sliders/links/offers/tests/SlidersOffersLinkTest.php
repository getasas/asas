<?php

declare(strict_types=1);

namespace Modules\Sliders\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Offers\Models\Offer;
use Modules\Offers\Testing\OffersHelpers;
use Modules\Providers\Models\Provider;
use Modules\Sliders\Models\Slider;
use Modules\Sliders\Testing\SlidersHelpers;
use Tests\TestCase;

/** The offers link: a banner that opens an offer shows only while the offer is live. */
final class SlidersOffersLinkTest extends TestCase
{
    use OffersHelpers, RefreshDatabase, SlidersHelpers;

    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists(Offer::class)) {
            $this->markTestSkipped('offers module not installed');
        }

        $this->bootOffers();
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    public function test_an_offer_banner_follows_the_offer_and_its_provider(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $offer = $this->offer($provider, [$service]);
        $this->banner('deal', ['target_type' => 'offer', 'target_id' => $offer->id]);

        $this->assertSame(['deal'], $this->publicTitles());

        $provider->forceFill(['status' => Provider::SUSPENDED])->save();
        $this->assertSame([], $this->publicTitles());

        $provider->forceFill(['status' => Provider::ACTIVE])->save();
        $offer->forceFill(['status' => Offer::DISABLED])->save();
        $this->assertSame([], $this->publicTitles());

        $this->api('POST', '/admin/sliders', $this->superAdmin(), ['title' => 'none', 'target_type' => 'offer', 'target_id' => 9999])->assertStatus(422);
        $this->assertNull(Slider::query()->where('title', 'none')->first());
    }
}
