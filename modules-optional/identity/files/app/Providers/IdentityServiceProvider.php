<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\Sms\SmsDriver;
use App\Http\Middleware\ActiveMiddleware;
use App\Http\Middleware\LimitAuthAttempts;
use App\Infrastructure\Sms\SmsManager;
use App\Infrastructure\Sms\SmsSender;
use App\Models\User;
use App\Support\Auth\RevocableJwtGuard;
use App\Support\Auth\UserTypes;
use App\Support\Modules\AccountEraser;
use App\Support\Modules\CurrentUser;
use App\Support\Modules\RouteGroups;
use App\Support\Modules\Seeders;
use App\Support\ProductionChecks;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Modules\Verification\Support\PhoneRules;

/**
 * Wiring of the identity module. Registered by folder (bootstrap/providers.php), so it arrives
 * and leaves with the module.
 */
class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        # One manager per app so a faked driver (tests) is the one every sender uses. OTP is the only sender today.
        $this->app->singleton(SmsManager::class);
        $this->app->bind(SmsDriver::class, fn ($app) => $app->make(SmsManager::class)->driver());
        $this->app->bind('identity.sms', fn ($app) => $app->make(SmsSender::class));

        # Defined in register so every provider's boot (module route loaders included) sees them.
        RouteGroups::define('client', ['auth:api', 'active']);
        CurrentUser::resolveUsing(fn () => auth('api')->user());
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('active', ActiveMiddleware::class);

        # The api guard: tymon's JWT guard plus the token version check (config/auth.php names this driver).
        Auth::extend('jwt-revocable', function ($app, string $name, array $config): RevocableJwtGuard {
            $guard = new RevocableJwtGuard($app['tymon.jwt'], $app['auth']->createUserProvider($config['provider']), $app['request']);
            $app->refresh('request', $guard, 'setRequest');

            return $guard;
        });

        # Morph alias of the model this module owns (docs/MODULE-CONVENTIONS.md): polymorphic columns
        # (ledger owners, wallets, notifications) store `user`, not the class name.
        Relation::morphMap(['user' => User::class]);

        # Attached when the route is matched, so route files stay untouched and route caching still works.
        Event::listen(RouteMatched::class, function (RouteMatched $event): void {
            $name    = $event->route->getName();
            $limited = array_merge((array) config('rate-limit.routes.login'), (array) config('rate-limit.routes.auth'));

            if ($name !== null && in_array($name, $limited, true)) {
                $event->route->middleware(LimitAuthAttempts::class);
            }
        });

        $this->wireUserTypes();

        ProductionChecks::addWarning('identity', function (): array {
            if ((int) config('rate-limit.login_per_minute') > 0) {
                return [];
            }

            return ['The login routes have no attempt limit (IDENTITY_LOGIN_LIMIT=off or RATE_LIMIT_LOGIN_PER_MINUTE=0).'];
        });

        ProductionChecks::addWarning('identity-phones', function (): array {
            if ((string) config('sms.driver') !== 'taqnyat' || PhoneRules::countries() === ['966']) {
                return [];
            }

            return ['The app accepts phone numbers of other countries than Saudi Arabia (VERIFICATION_PHONE_COUNTRIES) but SMS_DRIVER is taqnyat, a Saudi provider whose sender is registered with CST: check with Taqnyat that codes reach those countries, or use a provider that does.'];
        });

        Seeders::add(RoleSeeder::class, 20);
        Seeders::add(UserSeeder::class, 30);

        # Account deletion: personal data in shell tables (other layers register their own).
        AccountEraser::add('sessions', fn (User $user) => DB::table('sessions')->where('user_id', $user->id)->delete());

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            foreach (['users:purge-deleted', 'sms:prune'] as $command) {
                $schedule->command($command)->daily()->onOneServer()->withoutOverlapping()
                    ->onFailure(function () use ($command) {
                        log_activity('error', ['message' => 'Scheduled task failed', 'command' => $command]);
                    });
            }
        });

        ProductionChecks::add('identity', function (): array {
            $problems = [];

            if (strlen((string) config('jwt.secret')) < 32) {
                $problems[] = 'JWT_SECRET is missing or short: run php artisan jwt:secret.';
            }

            $driver = (string) config('sms.driver');

            if (! array_key_exists($driver, (array) config('sms.drivers'))) {
                $problems[] = "SMS_DRIVER is `{$driver}`: no code reaches a phone. Use a provider listed in config/sms.php.";
            }

            foreach (['IDENTITY_LOGIN_FIELD' => ['identity.login_field', ['email', 'phone', 'both']], 'IDENTITY_REGISTRATION' => ['identity.registration', ['open', 'closed']], 'IDENTITY_CODE_SIGNIN' => ['identity.code_signin', ['on', 'off']], 'IDENTITY_SIGNUP' => ['identity.signup', ['password', 'code']], 'IDENTITY_ADMIN_LOGIN' => ['identity.admin_login', ['password', 'code', 'both']]] as $key => [$config, $choices]) {
                if (! in_array(config($config), $choices, true)) {
                    $problems[] = "{$key} must be one of: ".implode(', ', $choices).'.';
                }
            }

            # A listed country with no number rule is silently left out: say so.
            $unknown = array_values(array_filter(
                array_map(fn ($code) => preg_replace('/\D/', '', (string) $code) ?? '', (array) config('verification.phone.countries', [])),
                fn ($code) => $code !== '' && ! array_key_exists($code, PhoneRules::rules()),
            ));

            if ($unknown !== []) {
                $problems[] = 'VERIFICATION_PHONE_COUNTRIES lists '.implode(', ', $unknown).', which has no number rule in config/verification.php: those numbers are refused. Use one of: '.implode(', ', array_keys(PhoneRules::rules())).'.';
            }

            try {
                if (Schema::hasTable('users') && User::query()->whereIn('email', UserSeeder::FIXED_EMAILS)->exists()) {
                    $problems[] = 'Sample accounts (admin@info.com and three more) exist with a known password: delete them before going live.';
                }
            } catch (\Throwable) {
                # The database cannot be reached from here: nothing to report.
            }

            return $problems;
        });
    }

    /**
     * The extra user types (identity.user-types): their sign-in routes get the same attempt limits as the client
     * ones, and staff types may reach admin routes. An unreadable list stops the app here, with the reason.
     */
    private function wireUserTypes(): void
    {
        $login = (array) config('rate-limit.routes.login');
        $auth  = (array) config('rate-limit.routes.auth');

        foreach (UserTypes::app() as $type) {
            $login[] = "{$type}.auth.login";
            $login[] = "{$type}.auth.login-code.verify";
            $auth[]  = "{$type}.auth.login-code";

            foreach (['auth.register', 'auth.verify', 'auth.resend', 'auth.forgot', 'auth.reset', 'profile.contact', 'profile.contact.confirm'] as $route) {
                $auth[] = "{$type}.{$route}";
            }
        }

        config(['rate-limit.routes.login' => array_values(array_unique($login)), 'rate-limit.routes.auth' => array_values(array_unique($auth))]);

        # config/rbac.php belongs to the admin module; without it there are no admin routes to reach.
        if (is_array(config('rbac.admin_types'))) {
            config(['rbac.admin_types' => array_values(array_unique([...config('rbac.admin_types'), ...UserTypes::staff()]))]);
        }
    }
}
