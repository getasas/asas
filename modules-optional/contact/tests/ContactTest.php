<?php

declare(strict_types=1);

namespace Modules\Contact\Tests;

use App\Http\Resources\BaseResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Contact\Http\Resources\ContactMessageDetailsResource;
use Modules\Contact\Http\Resources\ContactMessageResource;
use Modules\Contact\Models\ContactMessage;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class ContactTest extends TestCase
{
    use RefreshDatabase;

    private function as(?string $token = null): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $token ? $this->withToken($token) : $this->withoutToken();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
    }

    public function test_resources_extend_the_admin_base_resource(): void
    {
        $this->assertTrue(is_subclass_of(ContactMessageResource::class, BaseResource::class));
        $this->assertTrue(is_subclass_of(ContactMessageDetailsResource::class, BaseResource::class));
    }

    public function test_guest_can_submit_and_invalid_input_is_rejected(): void
    {
        $this->as()->postJson('/api/v1/client/contact', [])->assertStatus(422);

        $this->as()->postJson('/api/v1/client/contact', [
            'name' => 'Sara', 'email' => 'sara@example.com', 'subject' => 'Hello', 'message' => 'Question about my order',
        ])->assertOk()->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('contact_messages', ['email' => 'sara@example.com', 'is_read' => false]);
    }

    public function test_admin_lists_reads_replies_and_deletes(): void
    {
        $this->requiresAdmin();

        $this->seed();
        ContactMessage::create(['name' => 'Sara', 'email' => 'sara@example.com', 'subject' => 'Hello', 'message' => 'A question', 'is_read' => false]);
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());

        $this->as()->getJson('/api/v1/admin/contact-messages')->assertUnauthorized();
        $this->as($token)->getJson('/api/v1/admin/contact-messages')->assertOk()->assertJsonStructure(['status', 'message', 'data']);

        $message = ContactMessage::where('is_read', false)->firstOrFail();

        $this->as($token)->getJson("/api/v1/admin/contact-messages/{$message->id}")->assertOk();
        $this->assertTrue($message->fresh()->is_read);

        $this->as($token)->postJson("/api/v1/admin/contact-messages/{$message->id}/reply", [])->assertStatus(422);
        $this->as($token)->postJson("/api/v1/admin/contact-messages/{$message->id}/reply", ['reply' => 'Thanks'])->assertOk();
        $fresh = $message->fresh();
        $this->assertSame('Thanks', $fresh->reply);
        $this->assertNotNull($fresh->replied_at);
        $this->assertNotNull($fresh->replied_by);

        $this->as($token)->deleteJson("/api/v1/admin/contact-messages/{$message->id}")->assertOk();
        $this->assertNull(ContactMessage::find($message->id));
    }
}
