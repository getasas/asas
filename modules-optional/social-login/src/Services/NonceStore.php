<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\SocialLogin\Enums\Provider;
use Modules\SocialLogin\Exceptions\SocialLoginException;
use Modules\SocialLogin\Models\SocialNonce;
use Modules\SocialLogin\Verification\SocialIdentity;

/**
 * Makes an ID token work once.
 *
 * The app asks for a nonce, hands it to the provider's SDK (Apple: the value or its SHA-256) and sends it
 * back with the token. A nonce belongs to one purpose, and a linking nonce to one user. Where the option lets
 * a Google token come without a nonce, the token itself is remembered until it expires.
 */
class NonceStore
{
    /** @return array{nonce: string, expires_in: int} */
    public function issue(string $purpose, ?int $userId = null): array
    {
        SocialNonce::query()->where('expires_at', '<', now())->delete();

        $nonce = Str::random(40);
        $ttl   = max(60, (int) config('social-login.nonce_ttl', 600));

        SocialNonce::query()->create([
            'hash'       => hash('sha256', $nonce),
            'purpose'    => $purpose,
            'user_id'    => $userId,
            'expires_at' => now()->addSeconds($ttl),
        ]);

        return ['nonce' => $nonce, 'expires_in' => $ttl];
    }

    /**
     * Called with an identity that already passed every other check, so only a good token spends anything.
     *
     * @throws SocialLoginException
     */
    public function spend(SocialIdentity $identity, string $idToken, ?string $nonce, string $purpose, ?int $userId): void
    {
        if ($identity->nonce !== null) {
            $this->consume($identity->nonce, (string) $nonce, $purpose, $userId);

            return;
        }

        if ($identity->provider === Provider::Apple || config('social-login.google_nonce') !== 'optional') {
            throw SocialLoginException::invalidNonce();
        }

        $this->remember($identity, $idToken);
    }

    private function consume(string $claim, string $nonce, string $purpose, ?int $userId): void
    {
        $hash = hash('sha256', $nonce);

        if ($nonce === '' || (! hash_equals($nonce, $claim) && ! hash_equals($hash, $claim))) {
            throw SocialLoginException::invalidNonce();
        }

        # One delete: of two requests with the same nonce, one finds the row.
        $spent = SocialNonce::query()
            ->where('hash', $hash)
            ->where('purpose', $purpose)
            ->where('user_id', $userId)
            ->where('expires_at', '>', now())
            ->delete();

        if ($spent !== 1) {
            throw SocialLoginException::invalidNonce();
        }
    }

    private function remember(SocialIdentity $identity, string $idToken): void
    {
        # Only the signed part (header and payload) is kept: the signature can be re-encoded without breaking it.
        $signed = substr($idToken, 0, (int) strrpos($idToken, '.'));

        try {
            SocialNonce::query()->create([
                'hash'       => hash('sha256', 'spent:'.$signed),
                'purpose'    => SocialNonce::SPENT,
                'expires_at' => Carbon::createFromTimestamp($identity->expiresAt + (int) config('social-login.leeway', 60)),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw SocialLoginException::invalidNonce();
        }
    }
}
