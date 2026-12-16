<?php

declare(strict_types=1);

namespace Modules\Commission\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Commission\Models\CommissionDocument;
use Modules\Commission\Services\CommissionCloser;
use Modules\Commission\Testing\CommissionHelpers;
use Tests\TestCase;

final class CommissionApiTest extends TestCase
{
    use CommissionHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootCommission();
        Carbon::setTestNow('2026-12-10 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_owner_reads_its_statements_and_documents_and_another_provider_gets_404(): void
    {
        $owner    = $this->client();
        $provider = $this->activeProvider($owner);
        $other    = $this->activeProvider($stranger = $this->client());
        $this->pay(10000, 'order-1', ['dest_A' => 9000]);
        $this->link('dest_A', $provider);
        app(CommissionCloser::class)->closeDue(Carbon::parse('2027-01-05'));

        $list = $this->api('GET', "/provider/{$provider->id}/commission/statements", $owner)->assertOk();
        $list->assertJsonPath('data.items.0.total.minor', 1000)->assertJsonPath('data.items.0.commission.amount', '8.70');

        $statementId = $list->json('data.items.0.id');
        $show        = $this->api('GET', "/provider/{$provider->id}/commission/statements/{$statementId}", $owner)->assertOk();
        $show->assertJsonPath('data.documents.0.number', 'COM-2026-000001')->assertJsonPath('data.documents.0.lines.0.vat.minor', 130);

        $documentId = CommissionDocument::query()->value('id');
        $this->api('GET', "/provider/{$provider->id}/commission/documents/{$documentId}", $owner)->assertOk();
        $this->api('GET', "/provider/{$provider->id}/commission/documents/{$documentId}/print", $owner)
            ->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8')->assertSee('COM-2026-000001');

        // a member of another provider cannot use this provider's URL, nor read this provider's document through its own
        $this->api('GET', "/provider/{$provider->id}/commission/statements", $stranger)->assertNotFound();
        $this->api('GET', "/provider/{$other->id}/commission/documents/{$documentId}", $stranger)->assertNotFound();
        $this->api('GET', "/provider/{$provider->id}/commission/statements", null)->assertUnauthorized();
    }

    public function test_staff_without_earnings_access_is_refused_and_the_admin_lists_and_closes(): void
    {
        $owner    = $this->client();
        $staff    = $this->client();
        $provider = $this->activeProvider($owner, ['staff' => $staff]);
        $this->pay(10000, 'order-1', ['dest_A' => 9000]);
        $this->link('dest_A', $provider);

        $this->api('GET', "/provider/{$provider->id}/commission/statements", $staff)->assertForbidden();

        $admin = $this->superAdmin();
        Carbon::setTestNow('2027-01-05 12:00:00');
        $this->api('POST', '/admin/commission/close', $admin)->assertOk()->assertJsonCount(1, 'data.closed');
        $this->api('GET', '/admin/commission/statements?provider_id='.$provider->id, $admin)->assertOk()->assertJsonCount(1, 'data.items');
        $this->api('GET', '/admin/commission/documents?type=credit_note', $admin)->assertOk()->assertJsonCount(0, 'data.items');
        $this->api('GET', '/admin/commission/documents/'.CommissionDocument::query()->value('id').'/print', $admin)->assertOk()->assertSee('COM-2026-000001');

        // a client is not an admin
        $this->api('GET', '/admin/commission/statements', $owner)->assertForbidden();
    }
}
