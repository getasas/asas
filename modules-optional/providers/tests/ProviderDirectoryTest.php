<?php

declare(strict_types=1);

namespace Modules\Providers\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Providers\Models\Provider;
use Modules\Providers\Testing\ProvidersHelpers;
use Tests\TestCase;

/** The public provider directory: how a customer finds the provider_id that bookings need. */
final class ProviderDirectoryTest extends TestCase
{
    use ProvidersHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootProviders();
    }

    private function make(string $nameEn, string $status = Provider::ACTIVE, array $extra = []): Provider
    {
        return Provider::query()->forceCreate($extra + ['name_ar' => 'مزود '.$nameEn, 'name_en' => $nameEn, 'status' => $status]);
    }

    public function test_it_lists_only_active_providers_with_or_without_a_login(): void
    {
        $a = $this->make('Alpha');
        $this->make('Pending', Provider::PENDING);
        $this->make('Suspended', Provider::SUSPENDED);
        $this->make('Closed', Provider::CLOSED);
        $b = $this->make('Beta');

        foreach ([null, $this->client()] as $as) {
            $res = $this->api('GET', '/client/provider-directory', $as)->assertOk();

            $this->assertSame([$a->id, $b->id], array_column($res->json('data.items'), 'id'));
            $this->assertSame(2, $res->json('data.meta.total'));
        }
    }

    public function test_the_memberships_route_is_not_touched(): void
    {
        $owner = $this->client();
        $mine  = $this->activeProvider($owner);
        $this->make('Other');

        $res = $this->api('GET', '/client/providers', $owner)->assertOk();

        $this->assertSame([$mine->id], array_column($res->json('data'), 'id'));
        $this->api('GET', '/client/providers', null)->assertUnauthorized();
    }

    public function test_it_searches_both_names(): void
    {
        $this->make('Glow Salon');
        $this->make('Clinic One', Provider::ACTIVE, ['name_ar' => 'عيادة النور']);

        $this->assertSame(['Glow Salon'], array_column($this->api('GET', '/client/provider-directory?q=glow', null)->json('data.items'), 'name_en'));
        $this->assertSame(['Clinic One'], array_column($this->api('GET', '/client/provider-directory?q='.rawurlencode('النور'), null)->json('data.items'), 'name_en'));
        $this->assertSame([], $this->api('GET', '/client/provider-directory?q=nothing', null)->json('data.items'));
        $this->assertCount(2, $this->api('GET', '/client/provider-directory?q=', null)->json('data.items'));
    }

    public function test_a_search_never_brings_back_an_inactive_provider(): void
    {
        $this->make('Glow Pending', Provider::PENDING);
        $this->make('Glow Suspended', Provider::SUSPENDED);

        $this->assertSame(0, $this->api('GET', '/client/provider-directory?q=glow', null)->json('data.meta.total'));
    }

    public function test_it_pages_the_list(): void
    {
        foreach (range(1, 5) as $i) {
            $this->make("P{$i}");
        }

        $first = $this->api('GET', '/client/provider-directory?per_page=2&page=1', null)->assertOk();
        $last  = $this->api('GET', '/client/provider-directory?per_page=2&page=3', null)->assertOk();

        $this->assertSame(['page' => 1, 'per_page' => 2, 'total' => 5, 'last_page' => 3], $first->json('data.meta'));
        $this->assertCount(2, $first->json('data.items'));
        $this->assertCount(1, $last->json('data.items'));
        $this->assertSame('P5', $last->json('data.items.0.name_en'));
    }

    public function test_per_page_is_capped_and_checked(): void
    {
        config(['providers.max_per_page' => 3]);
        foreach (range(1, 5) as $i) {
            $this->make("P{$i}");
        }

        $this->assertSame(3, $this->api('GET', '/client/provider-directory?per_page=50', null)->json('data.meta.per_page'));
        $this->api('GET', '/client/provider-directory?per_page=0', null)->assertStatus(422);
    }

    public function test_the_detail_of_an_active_provider(): void
    {
        $p = $this->make('Alpha', Provider::ACTIVE, ['description_ar' => 'وصف', 'description_en' => 'About']);

        $this->api('GET', "/client/provider-directory/{$p->id}", null)->assertOk()
            ->assertJsonPath('data.id', $p->id)
            ->assertJsonPath('data.name_en', 'Alpha')
            ->assertJsonPath('data.description_en', 'About');
    }

    public function test_the_detail_of_an_inactive_or_unknown_provider_is_a_404(): void
    {
        foreach ([Provider::PENDING, Provider::SUSPENDED, Provider::CLOSED] as $status) {
            $p = $this->make("In {$status}", $status);

            $this->api('GET', "/client/provider-directory/{$p->id}", null)->assertNotFound();
        }

        $this->api('GET', '/client/provider-directory/999999', null)->assertNotFound();
        $this->api('GET', '/client/provider-directory/abc', null)->assertNotFound();
    }

    public function test_a_provider_that_is_suspended_later_disappears(): void
    {
        $p = $this->make('Alpha');
        $this->api('GET', "/client/provider-directory/{$p->id}", null)->assertOk();

        $p->forceFill(['status' => Provider::SUSPENDED])->save();

        $this->api('GET', "/client/provider-directory/{$p->id}", null)->assertNotFound();
        $this->assertSame(0, $this->api('GET', '/client/provider-directory', null)->json('data.meta.total'));
    }

    public function test_no_private_field_leaves_the_server(): void
    {
        $owner = $this->client(['email' => 'owner-secret@example.test', 'phone' => '551234567']);
        $p     = $this->activeProvider($owner);
        $p->forceFill([
            'contact_phone'           => '0559998877', 'contact_email' => 'contact-secret@example.test',
            'commercial_registration' => 'CR-777', 'tax_number' => 'TAX-888',
            'bank_details'            => Provider::encryptBank(['iban' => 'SA0380000000608010167519']),
            'gateway_destination_id'  => 'dest_secret_1',
        ])->save();

        foreach (['/client/provider-directory', "/client/provider-directory/{$p->id}"] as $path) {
            $res  = $this->api('GET', $path, null)->assertOk();
            $item = $res->json('data.items.0') ?? $res->json('data');

            $this->assertSame(['id', 'name_ar', 'name_en', 'description_ar', 'description_en', 'logo'], array_keys($item));

            $body = $res->getContent();
            foreach (['owner-secret', '551234567', '0559998877', 'contact-secret', 'CR-777', 'TAX-888', 'SA0380', 'dest_secret_1', 'bank_details', 'members', 'owes', 'debt', 'approved_at', 'commission'] as $needle) {
                $this->assertStringNotContainsString($needle, $body, "'{$needle}' must not appear in {$path}");
            }
        }
    }

    public function test_it_answers_in_arabic(): void
    {
        $this->withHeader('Accept-Language', 'ar');

        $this->api('GET', '/client/provider-directory?per_page=0', null)->assertStatus(422);
        $this->api('GET', '/client/provider-directory/999999', null)->assertNotFound()->assertJsonPath('message', 'العنصر المطلوب غير موجود');
    }
}
