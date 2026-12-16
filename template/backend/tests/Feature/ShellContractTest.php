<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pins the public shape of the shell's own endpoints ({status, message, data}).
 */
class ShellContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function assertEnvelope($response, int $status, string $state = 'success'): void
    {
        $response->assertStatus($status)->assertJsonStructure(['status', 'message', 'data']);
        $this->assertSame($state, $response->json('status'));
    }

    public function test_shared_endpoints(): void
    {
        $this->assertEnvelope($this->getJson('/api/v1/config/bootstrap'), 200);
        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('status', 'healthy');
    }
}
