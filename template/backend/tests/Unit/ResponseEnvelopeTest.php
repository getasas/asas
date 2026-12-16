<?php

namespace Tests\Unit;

use Tests\TestCase;

class ResponseEnvelopeTest extends TestCase
{
    public function test_success_envelope_has_status_message_data(): void
    {
        $response = json(['id' => 1], 'Created', headerStatus: 201);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame(
            ['status' => 'success', 'message' => 'Created', 'data' => ['id' => 1]],
            $response->getData(true)
        );
    }

    public function test_string_first_argument_is_the_message(): void
    {
        $this->assertSame(
            ['status' => 'success', 'message' => 'Done', 'data' => null],
            json('Done')->getData(true)
        );
    }

    public function test_error_envelope_keeps_the_same_keys(): void
    {
        $response = json(message: 'Boom', status: 'error', headerStatus: 500);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame(['status', 'message', 'data'], array_keys($response->getData(true)));
        $this->assertSame('error', $response->getData(true)['status']);
    }

    public function test_unknown_api_route_uses_the_envelope(): void
    {
        $body = $this->getJson('/api/v1/does-not-exist')->assertNotFound()->json();

        $this->assertArrayHasKey('status', $body);
        $this->assertArrayHasKey('message', $body);
    }
}
