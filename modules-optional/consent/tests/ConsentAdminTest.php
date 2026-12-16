<?php

declare(strict_types=1);

namespace Modules\Consent\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Consent\Models\ConsentDocument;
use Modules\Consent\Testing\ConsentHelpers;
use Tests\TestCase;

final class ConsentAdminTest extends TestCase
{
    use ConsentHelpers, RefreshDatabase;

    private const ALL = [
        'admin.consent-documents.index', 'admin.consent-documents.show', 'admin.consent-documents.store',
        'admin.consent-documents.update', 'admin.consent-documents.destroy', 'admin.consent-documents.publish',
        'admin.consent-acceptances.index',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        $this->seed();
        $this->bootConsent();
        $this->artisan('permissions:sync')->assertSuccessful();
    }

    public function test_a_draft_is_edited_then_published_and_never_changes_again(): void
    {
        $admin = $this->staff(self::ALL);

        $id = $this->api('POST', '/admin/consent-documents', $admin, $this->draftData(requires: false))
            ->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.version', null)->json('data.id');

        $this->api('PUT', "/admin/consent-documents/{$id}", $admin, ['content' => ['ar' => 'نص جديد', 'en' => 'New text']])
            ->assertOk()->assertJsonPath('data.content.en', 'New text');

        // The first version of a kind always asks for acceptance.
        $this->api('POST', "/admin/consent-documents/{$id}/publish", $admin)
            ->assertOk()->assertJsonPath('data.version', 1)->assertJsonPath('data.requires_acceptance', true);

        $this->api('PUT', "/admin/consent-documents/{$id}", $admin, ['requires_acceptance' => false])
            ->assertStatus(409)->assertJsonPath('data.error_code', 'CONSENT_ALREADY_PUBLISHED');
        $this->api('DELETE', "/admin/consent-documents/{$id}", $admin)->assertStatus(409);
        $this->api('POST', "/admin/consent-documents/{$id}/publish", $admin)->assertStatus(409);

        $this->assertSame(2, $this->publish('privacy', false)->number);
        $this->assertSame(1, $this->publish('terms')->number);

        $this->api('GET', '/admin/consent-documents?kind=privacy', $admin)->assertOk()->assertJsonPath('data.meta.total', 2);
        $this->api('GET', "/admin/consent-documents/{$id}", $admin)->assertOk()->assertJsonPath('data.status', 'published');
    }

    public function test_a_draft_can_be_deleted_and_needs_both_languages(): void
    {
        $admin = $this->staff(self::ALL);

        $this->api('POST', '/admin/consent-documents', $admin, ['kind' => 'privacy', 'title' => ['ar' => 'x'], 'content' => ['ar' => 'x', 'en' => 'x']])
            ->assertStatus(422);
        $this->api('POST', '/admin/consent-documents', $admin, ['kind' => 'cookies'] + $this->draftData())->assertStatus(422);

        $id = $this->api('POST', '/admin/consent-documents', $admin, $this->draftData())->json('data.id');
        $this->api('DELETE', "/admin/consent-documents/{$id}", $admin)->assertOk();
        $this->assertNull(ConsentDocument::query()->find($id));
    }

    public function test_guests_users_and_staff_without_the_permission_are_refused(): void
    {
        $this->api('GET', '/admin/consent-documents')->assertUnauthorized();
        $this->api('GET', '/admin/consent-documents', $this->member())->assertForbidden();
        $this->api('POST', '/admin/consent-documents', $this->staff(['admin.consent-documents.index']), $this->draftData())->assertForbidden();
        $this->api('GET', '/admin/consent-acceptances', $this->staff(['admin.consent-documents.index']))->assertForbidden();
    }

    public function test_staff_read_the_records(): void
    {
        $document = $this->publish();
        $user     = $this->member();

        $this->api('POST', '/client/consent/accept', $user, ['consents' => [$document->id]])->assertOk();

        $this->api('GET', "/admin/consent-acceptances?user_id={$user->id}", $this->staff(self::ALL))
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.items.0.user.name', 'Sara Ali')
            ->assertJsonPath('data.items.0.version', 1)
            ->assertJsonPath('data.items.0.content_hash', $document->content_hash);
    }
}
