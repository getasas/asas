<?php

declare(strict_types=1);

namespace Modules\Offers\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Approvals\Approvals;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Offers\Exceptions\OffersMisconfigured;
use Modules\Offers\Models\Offer;
use Modules\Offers\OffersServiceProvider;
use Modules\Offers\Testing\OffersHelpers;
use Modules\Providers\Models\ProviderMember;
use Tests\TestCase;

/** The three APIs and the approval flow: provider writes, admin decides, customers see only what is live. */
final class OfferApiTest extends TestCase
{
    use OffersHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootOffers();
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    private function create($provider, $owner, array $serviceIds, array $over = [])
    {
        return $this->api('POST', "/provider/{$provider->id}/offers", $owner, $this->offerBody($serviceIds, $over));
    }

    public function test_a_new_offer_waits_for_approval_and_is_not_public_until_approved(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();

        $id = $this->create($provider, $owner, [$service->id])->assertCreated()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.percent', '20')->assertJsonPath('data.service_ids.0', $service->id)->json('data.id');

        $this->assertSame(1, ApprovalRequest::query()->where('approvable_type', 'offer')->where('approvable_id', $id)->count());
        $this->api('GET', "/client/offers?provider_id={$provider->id}", null)->assertOk()->assertJsonCount(0, 'data.items');

        $this->api('POST', "/admin/offers/{$id}/approve", $this->superAdmin())->assertOk()->assertJsonPath('data.status', 'active');

        $this->api('GET', "/client/offers?provider_id={$provider->id}", null)->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.services.0.price.minor', 10000)->assertJsonPath('data.items.0.services.0.price_after.minor', 8000)
            ->assertJsonMissingPath('data.items.0.uses');
        $this->api('GET', "/client/offers?service_id={$service->id}", null)->assertOk()->assertJsonCount(1, 'data.items');

        // and it is used when booking
        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()->assertJsonPath('data.subtotal.minor', 8000);
    }

    public function test_the_public_list_needs_a_filter_and_hides_used_up_offers(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $offer                  = $this->offer($provider, [$service], ['max_uses' => 1]);

        $this->api('GET', '/client/offers', null)->assertStatus(422);

        $this->api('GET', "/client/offers?provider_id={$provider->id}", null)->assertOk()->assertJsonCount(1, 'data.items');
        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated();
        $this->api('GET', "/client/offers?provider_id={$provider->id}", null)->assertOk()->assertJsonCount(0, 'data.items');
        $this->assertSame(1, $offer->openUses());
    }

    public function test_a_rejection_keeps_the_reason_and_an_edit_sends_it_back(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $id                           = $this->create($provider, $owner, [$service->id])->assertCreated()->json('data.id');

        $this->api('POST', "/admin/offers/{$id}/reject", $this->superAdmin(), [])->assertStatus(422);
        $this->api('POST', "/admin/offers/{$id}/reject", $this->superAdmin(), ['reason' => 'Too deep'])->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.reject_reason', 'Too deep');
        $this->api('POST', "/admin/offers/{$id}/approve", $this->superAdmin())->assertStatus(409)->assertJsonPath('data.error_code', 'OFFER_NOT_PENDING');

        $this->api('GET', "/provider/{$provider->id}/offers/{$id}", $owner)->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.reject_reason', 'Too deep');

        $this->api('PUT', "/provider/{$provider->id}/offers/{$id}", $owner, ['percent' => '10'])->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.reject_reason', null);
        $this->api('POST', "/admin/offers/{$id}/approve", $this->superAdmin())->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.reject_reason', null);
    }

    public function test_changing_what_the_customer_gets_sends_a_live_offer_back_but_a_new_name_does_not(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $id                           = $this->create($provider, $owner, [$service->id])->assertCreated()->json('data.id');
        $this->api('POST', "/admin/offers/{$id}/approve", $this->superAdmin())->assertOk();

        $this->api('PUT', "/provider/{$provider->id}/offers/{$id}", $owner, ['name_en' => 'Renamed', 'is_active' => false])->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.name_en', 'Renamed');
        $this->api('PUT', "/provider/{$provider->id}/offers/{$id}", $owner, ['is_active' => true, 'percent' => '20'])->assertOk()->assertJsonPath('data.status', 'active'); // the same value is no change

        foreach ([['percent' => '30'], ['max_uses' => 5], ['ends_at' => '2026-12-29T00:00:00+03:00']] as $change) {
            $this->api('PUT', "/provider/{$provider->id}/offers/{$id}", $owner, $change)->assertOk()->assertJsonPath('data.status', 'pending');
            $this->api('POST', "/admin/offers/{$id}/approve", $this->superAdmin())->assertOk();
        }

        $other = $this->service($provider, 5000, 30, 'حلاقة');
        $this->api('PUT', "/provider/{$provider->id}/offers/{$id}", $owner, ['service_ids' => [$service->id, $other->id]])->assertOk()->assertJsonPath('data.status', 'pending');

        // while it waits, a pending offer is edited in place (one request stays open)
        $this->api('PUT', "/provider/{$provider->id}/offers/{$id}", $owner, ['percent' => '35'])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertSame(1, ApprovalRequest::query()->where('approvable_id', $id)->where('status', 'pending')->count());
    }

    public function test_with_approval_off_an_offer_is_live_at_once(): void
    {
        config(['offers.approval' => 'off']);
        [$provider, $owner, $service] = $this->bookableProvider();

        $this->create($provider, $owner, [$service->id])->assertCreated()->assertJsonPath('data.status', 'active');
        $this->assertSame(0, ApprovalRequest::query()->count());
        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()->assertJsonPath('data.subtotal.minor', 8000);
    }

    public function test_the_admin_can_disable_and_enable_and_the_provider_cannot_undo_it(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $offer                        = $this->offer($provider, [$service]);

        $this->api('POST', "/admin/offers/{$offer->id}/disable", $this->superAdmin())->assertOk()->assertJsonPath('data.status', 'disabled');
        $this->api('POST', "/admin/offers/{$offer->id}/disable", $this->superAdmin())->assertStatus(409)->assertJsonPath('data.error_code', 'OFFER_ALREADY_DISABLED');

        $this->api('PUT', "/provider/{$provider->id}/offers/{$offer->id}", $owner, ['percent' => '10', 'is_active' => true])->assertOk()->assertJsonPath('data.status', 'disabled');
        $this->book($this->client(), $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated()->assertJsonPath('data.subtotal.minor', 10000);

        $this->api('POST', "/admin/offers/{$offer->id}/enable", $this->superAdmin())->assertOk()->assertJsonPath('data.status', 'active');
        $this->api('POST', "/admin/offers/{$offer->id}/enable", $this->superAdmin())->assertStatus(409)->assertJsonPath('data.error_code', 'OFFER_NOT_DISABLED');
    }

    public function test_disabling_a_pending_offer_closes_its_request(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $id                           = $this->create($provider, $owner, [$service->id])->assertCreated()->json('data.id');

        $this->api('POST', "/admin/offers/{$id}/disable", $this->superAdmin())->assertOk()->assertJsonPath('data.status', 'disabled');
        $this->assertSame(0, ApprovalRequest::query()->where('approvable_id', $id)->where('status', 'pending')->count());
    }

    public function test_an_offer_without_services_cannot_be_approved(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $offer                  = $this->offer($provider, [$service], ['status' => Offer::PENDING]);
        app(Approvals::class)->submit($offer, ['status' => 'active']);
        $offer->services()->delete(); // the service links were removed meanwhile

        $this->api('POST', "/admin/offers/{$offer->id}/approve", $this->superAdmin())->assertStatus(422)->assertJsonPath('data.error_code', 'OFFER_NO_SERVICES');
        $this->assertSame('pending', $offer->refresh()->status);
    }

    public function test_services_must_be_the_providers_own_and_the_values_must_make_sense(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        [, , $foreign]                = $this->bookableProvider();

        $this->create($provider, $owner, [$foreign->id])->assertStatus(422)->assertJsonPath('data.error_code', 'OFFER_INVALID_SERVICES');
        $this->create($provider, $owner, [$service->id, 999999])->assertStatus(422)->assertJsonPath('data.error_code', 'OFFER_INVALID_SERVICES');
        $this->create($provider, $owner, [$service->id], ['percent' => '71'])->assertStatus(422)->assertJsonPath('data.error_code', 'OFFER_INVALID_DISCOUNT');
        $this->create($provider, $owner, [$service->id], ['percent' => '0'])->assertStatus(422)->assertJsonPath('data.error_code', 'OFFER_INVALID_DISCOUNT');
        $this->create($provider, $owner, [$service->id], ['discount_type' => 'fixed', 'amount' => '0'])->assertStatus(422)->assertJsonPath('data.error_code', 'OFFER_INVALID_DISCOUNT');
        $this->create($provider, $owner, [$service->id], ['ends_at' => '2026-12-13T00:00:00+03:00'])->assertStatus(422)->assertJsonPath('data.error_code', 'OFFER_INVALID_DATES');
        $this->create($provider, $owner, [$service->id], ['starts_at' => '2026-12-20T00:00:00+03:00', 'ends_at' => '2026-12-19T00:00:00+03:00'])->assertStatus(422)->assertJsonPath('data.error_code', 'OFFER_INVALID_DATES');
        $this->create($provider, $owner, [])->assertStatus(422);

        $this->create($provider, $owner, [$service->id], ['discount_type' => 'fixed', 'amount' => '15.50'])->assertCreated()->assertJsonPath('data.amount.minor', 1550)->assertJsonPath('data.percent', null);
        $this->create($provider, $owner, [$service->id], ['percent' => '12.5', 'name_ar' => 'ثاني'])->assertCreated()->assertJsonPath('data.percent', '12.5');

        $this->assertSame(0, Offer::query()->where('provider_id', $foreign->provider_id)->count());
    }

    public function test_only_the_owner_and_managers_of_that_provider_manage_offers(): void
    {
        $manager                      = $this->client();
        $staff                        = $this->client();
        [$provider, $owner, $service] = $this->bookableProvider([ProviderMember::MANAGER => $manager, ProviderMember::STAFF => $staff]);
        [$other, $otherOwner]         = $this->bookableProvider();

        $this->create($provider, $manager, [$service->id])->assertCreated();
        $this->create($provider, $staff, [$service->id])->assertForbidden();
        $this->create($provider, $otherOwner, [$service->id])->assertNotFound(); // an outsider does not learn the provider exists
        $this->create($provider, $this->client(), [$service->id])->assertNotFound();
        $this->api('GET', "/provider/{$provider->id}/offers", null)->assertUnauthorized();

        $id = $this->create($provider, $owner, [$service->id])->json('data.id');
        $this->api('GET', "/provider/{$other->id}/offers/{$id}", $otherOwner)->assertNotFound();
        $this->api('PUT', "/provider/{$other->id}/offers/{$id}", $otherOwner, ['name_en' => 'x'])->assertNotFound();
        $this->api('DELETE', "/provider/{$other->id}/offers/{$id}", $otherOwner)->assertNotFound();
    }

    public function test_the_provider_lists_filters_and_deletes_offers_and_a_delete_closes_the_request(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $id                           = $this->create($provider, $owner, [$service->id])->assertCreated()->json('data.id');
        $this->offer($provider, [$service]);

        $this->api('GET', "/provider/{$provider->id}/offers", $owner)->assertOk()->assertJsonCount(2, 'data.items')->assertJsonPath('data.meta.total', 2);
        $this->api('GET', "/provider/{$provider->id}/offers?status=pending", $owner)->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $id);

        $this->api('DELETE', "/provider/{$provider->id}/offers/{$id}", $owner)->assertOk();
        $this->assertSame(0, ApprovalRequest::query()->where('approvable_id', $id)->where('status', 'pending')->count());
        $this->api('GET', "/provider/{$provider->id}/offers/{$id}", $owner)->assertNotFound();
    }

    public function test_the_admin_lists_with_filters_and_needs_the_permission(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $a                      = $this->offer($provider, [$service]);
        $b                      = $this->offer($provider, [$service], ['status' => Offer::PENDING]);

        $this->api('GET', '/admin/offers', $this->superAdmin())->assertOk()->assertJsonPath('data.meta.total', 2);
        $this->api('GET', '/admin/offers?status=pending', $this->superAdmin())->assertOk()->assertJsonPath('data.items.0.id', $b->id)->assertJsonPath('data.items.0.provider.id', $provider->id);
        $this->api('GET', "/admin/offers/{$a->id}", $this->superAdmin())->assertOk()->assertJsonPath('data.uses', 0);

        $this->api('GET', '/admin/offers', $this->staff([]))->assertForbidden();
        $this->api('GET', '/admin/offers', $this->staff(['admin.offers.index']))->assertOk();
        $this->api('POST', "/admin/offers/{$b->id}/approve", $this->staff(['admin.offers.index']))->assertForbidden();
        $this->api('GET', '/admin/offers', $this->client())->assertForbidden();
    }

    public function test_a_bad_option_stops_the_app_at_boot(): void
    {
        config(['offers.max_discount_percent' => '100']);

        $this->expectException(OffersMisconfigured::class);
        (new OffersServiceProvider($this->app))->boot();
    }
}
