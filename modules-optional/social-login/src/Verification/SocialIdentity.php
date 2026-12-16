<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Verification;

use Modules\SocialLogin\Enums\Provider;

/** What a verified ID token says. */
final readonly class SocialIdentity
{
    public function __construct(
        public Provider $provider,
        public string $subject,
        public ?string $email,
        public bool $emailVerified,
        public ?string $hostedDomain,
        public ?string $name,
        public string $audience,
        public ?string $nonce,
        public int $expiresAt,
    ) {}

    /**
     * Does the provider run this mailbox, so its word is enough to hand over an existing account? Google does
     * for @gmail.com and for a Google Workspace domain (`hd`); another address was verified once and may have
     * changed hands since.
     */
    public function isAuthoritativeForEmail(): bool
    {
        if (! $this->emailVerified || $this->email === null) {
            return false;
        }

        return $this->provider === Provider::Apple || str_ends_with($this->email, '@gmail.com') || $this->hostedDomain !== null;
    }
}
