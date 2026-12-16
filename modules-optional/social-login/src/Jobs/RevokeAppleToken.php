<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Log;
use Modules\SocialLogin\Services\AppleTokens;
use Throwable;

/**
 * Hands an Apple refresh token back after an account was deleted or unlinked. Encrypted on the queue: the
 * database row that held the token is gone.
 */
class RevokeAppleToken implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(
        private readonly string $refreshToken,
        private readonly string $clientId,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(AppleTokens $apple): void
    {
        if (! $apple->isConfigured()) {
            Log::error('social-login: an Apple token was not revoked, the Apple key is not configured.');

            return;
        }

        try {
            $apple->revoke($this->refreshToken, $this->clientId);
        } catch (Throwable $e) {
            # With no worker there is no retry, and a deletion must not fail because Apple did.
            if ($this->job === null || $this->job instanceof SyncJob) {
                Log::error('social-login: an Apple token was not revoked.', ['reason' => $e->getMessage()]);

                return;
            }

            throw $e;
        }
    }
}
