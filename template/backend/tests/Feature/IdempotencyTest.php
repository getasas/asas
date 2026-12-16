<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class IdempotencyTest extends TestCase
{
    private int $runs = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->runs = 0;

        Route::middleware(['api', 'idempotency'])->post('/api/_t/optional', function (Request $request) {
            $this->runs++;

            return response()->json(['run' => $this->runs, 'amount' => $request->input('amount')], 201);
        });

        Route::middleware(['api', 'idempotency:required'])->post('/api/_t/required', fn () => response()->json(['ok' => true], 201));

        Route::middleware(['api', 'idempotency'])->post('/api/_t/boom', function () {
            $this->runs++;

            return response()->json(['message' => 'boom'], 500);
        });

        Route::middleware(['api', 'idempotency'])->get('/api/_t/read', function () {
            $this->runs++;

            return response()->json(['run' => $this->runs]);
        });
    }

    public function test_a_repeat_with_the_same_key_replays_the_first_response(): void
    {
        $headers = ['Idempotency-Key' => 'key-0001-aaaa'];

        $first  = $this->postJson('/api/_t/optional', ['amount' => 5], $headers)->assertCreated();
        $second = $this->postJson('/api/_t/optional', ['amount' => 5], $headers)->assertCreated();

        $this->assertSame(1, $this->runs);
        $second->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($first->json('run'), $second->json('run'));
        $this->assertNull($first->headers->get('Idempotent-Replayed'));
    }

    public function test_the_same_key_with_a_different_body_is_refused(): void
    {
        $headers = ['Idempotency-Key' => 'key-0002-bbbb'];

        $this->postJson('/api/_t/optional', ['amount' => 5], $headers)->assertCreated();
        $this->postJson('/api/_t/optional', ['amount' => 9], $headers)
            ->assertStatus(422)
            ->assertJsonPath('data.error_code', 'IDEMPOTENCY_KEY_REUSED');

        $this->assertSame(1, $this->runs);
    }

    public function test_different_keys_run_separately(): void
    {
        $this->postJson('/api/_t/optional', ['amount' => 5], ['Idempotency-Key' => 'key-0003-cccc']);
        $this->postJson('/api/_t/optional', ['amount' => 5], ['Idempotency-Key' => 'key-0004-dddd']);

        $this->assertSame(2, $this->runs);
    }

    public function test_without_a_key_the_request_just_runs_unless_the_key_is_required(): void
    {
        $this->postJson('/api/_t/optional', ['amount' => 5]);
        $this->postJson('/api/_t/optional', ['amount' => 5]);
        $this->assertSame(2, $this->runs);

        $this->postJson('/api/_t/required')
            ->assertStatus(422)
            ->assertJsonPath('data.error_code', 'IDEMPOTENCY_KEY_REQUIRED');
        $this->postJson('/api/_t/required', [], ['Idempotency-Key' => 'key-0005-eeee'])->assertCreated();
    }

    public function test_a_malformed_key_is_refused(): void
    {
        $this->postJson('/api/_t/optional', [], ['Idempotency-Key' => 'short'])
            ->assertStatus(422)
            ->assertJsonPath('data.error_code', 'IDEMPOTENCY_KEY_INVALID');
        $this->postJson('/api/_t/optional', [], ['Idempotency-Key' => 'has spaces and !! symbols'])->assertStatus(422);

        $this->assertSame(0, $this->runs);
    }

    public function test_a_request_still_running_is_refused_with_409(): void
    {
        $key      = 'key-0006-ffff';
        $cacheKey = 'idempotency:'.sha1('ip:127.0.0.1|POST|api/_t/optional|'.$key);
        $lock     = Cache::lock($cacheKey.':lock', 30);
        $this->assertTrue($lock->get());

        $this->postJson('/api/_t/optional', ['amount' => 5], ['Idempotency-Key' => $key])
            ->assertStatus(409)
            ->assertJsonPath('data.error_code', 'IDEMPOTENCY_CONFLICT');
        $this->assertSame(0, $this->runs);

        $lock->release();
        $this->postJson('/api/_t/optional', ['amount' => 5], ['Idempotency-Key' => $key])->assertCreated();
    }

    public function test_server_errors_are_not_stored_so_the_client_can_retry(): void
    {
        $headers = ['Idempotency-Key' => 'key-0007-gggg'];

        $this->postJson('/api/_t/boom', [], $headers)->assertStatus(500);
        $this->postJson('/api/_t/boom', [], $headers)->assertStatus(500);

        $this->assertSame(2, $this->runs);
    }

    public function test_reads_are_never_touched(): void
    {
        $headers = ['Idempotency-Key' => 'key-0008-hhhh'];

        $this->getJson('/api/_t/read', $headers);
        $this->getJson('/api/_t/read', $headers);

        $this->assertSame(2, $this->runs);
    }
}
