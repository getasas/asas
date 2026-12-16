<?php

declare(strict_types=1);

namespace Modules\SocialLogin;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\UserRelations;
use App\Support\ProductionChecks;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\SocialLogin\Enums\Provider;
use Modules\SocialLogin\Models\SocialAccount;
use Modules\SocialLogin\Services\AppleTokens;
use Modules\SocialLogin\Services\SocialLinks;

class SocialLoginServiceProvider extends ModuleServiceProvider
{
    /** Guessing and replaying are limited per IP by identity's own limiter (RATE_LIMIT_AUTH_PER_MINUTE). */
    private const LIMITED = [
        'client.auth.social.nonce',
        'client.auth.social.sign-in',
        'client.profile.social.nonce',
        'client.profile.social.link',
    ];

    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'social-login';
    }

    public function boot(): void
    {
        parent::boot();

        Relation::morphMap(['social_account' => SocialAccount::class]);
        UserRelations::add('socialAccounts', fn (User $user) => $user->hasMany(SocialAccount::class));

        # Account deletion: the links go, and Apple gets its token back.
        AccountEraser::add('social-login', fn (User $user) => app(SocialLinks::class)->forget($user));

        config(['rate-limit.routes.auth' => array_values(array_unique([...(array) config('rate-limit.routes.auth', []), ...self::LIMITED]))]);

        $this->productionChecks();
    }

    private function productionChecks(): void
    {
        ProductionChecks::add('social-login', function (): array {
            $problems = [];

            foreach (['SOCIAL_LOGIN_PROVIDERS' => ['providers', ['google', 'apple', 'both']], 'SOCIAL_LOGIN_EMAIL_MATCH' => ['email_match', ['refuse', 'link']], 'SOCIAL_LOGIN_GOOGLE_NONCE' => ['google_nonce', ['required', 'optional']]] as $key => [$config, $choices]) {
                if (! in_array(config("social-login.{$config}"), $choices, true)) {
                    $problems[] = "{$key} must be one of: ".implode(', ', $choices).'.';
                }
            }

            return $problems;
        });

        # A provider with no client id fails closed (SOCIAL_PROVIDER_OFF), so it warns and does not stop a deploy.
        ProductionChecks::addWarning('social-login', function (): array {
            $warnings = [];

            foreach (Provider::cases() as $provider) {
                if ($provider->isChosen() && $provider->clientIds() === []) {
                    $warnings[] = strtoupper($provider->value)."_CLIENT_IDS is empty: {$provider->label()} sign-in is off. Set it, or leave the provider out of SOCIAL_LOGIN_PROVIDERS.";
                }
            }

            if (Provider::Apple->isOn() && ! app(AppleTokens::class)->isConfigured()) {
                $warnings[] = 'APPLE_TEAM_ID, APPLE_KEY_ID or APPLE_PRIVATE_KEY is empty: Apple tokens are not revoked on account deletion, which the App Store requires of iOS apps.';
            }

            return $warnings;
        });
    }
}
