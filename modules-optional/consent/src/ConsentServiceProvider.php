<?php

declare(strict_types=1);

namespace Modules\Consent;

use App\Events\UserRegistered;
use App\Models\User;
use App\Support\Modules\AccountEraser;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\UserRelations;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Modules\Consent\Console\PruneConsentCommand;
use Modules\Consent\Exceptions\ConsentMisconfigured;
use Modules\Consent\Http\Middleware\EnsureConsent;
use Modules\Consent\Http\Middleware\RequireSignupConsent;
use Modules\Consent\Models\ConsentAcceptance;
use Modules\Consent\Models\ConsentDocument;
use Modules\Consent\Services\ConsentService;

class ConsentServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'consent';
    }

    protected function moduleCommands(): array
    {
        return [PruneConsentCommand::class];
    }

    public function boot(): void
    {
        $this->assertOptions();

        parent::boot();

        // Each module registers its own morph aliases (docs/MODULE-CONVENTIONS.md).
        Relation::morphMap(['consent_document' => ConsentDocument::class, 'consent_acceptance' => ConsentAcceptance::class]);

        $this->app['router']->aliasMiddleware('consent', EnsureConsent::class);

        UserRelations::add('consent_acceptances', fn (User $user) => $user->hasMany(ConsentAcceptance::class));

        // The records stay (evidence) for retention-years from now; with on-delete=clear the IP and user agent go.
        AccountEraser::add('consent', function (User $user): void {
            $consent = $this->app->make(ConsentService::class);
            $consent->closeRecords((int) $user->getKey());

            if (config('consent.on_delete') === 'clear') {
                $consent->eraseTraces((int) $user->getKey());
            }
        });

        // Runs with every retention, forever included: it also dates the records before the account row is purged.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('consent:prune')->daily()->onOneServer()->withoutOverlapping();
        });

        // Added when the route is matched, as identity does, so no other module's route file changes.
        Event::listen(RouteMatched::class, function (RouteMatched $event): void {
            if ($event->route->getName() === 'client.auth.register') {
                $this->attach($event->route, RequireSignupConsent::class);
            }

            if ($this->guards($event->route)) {
                $this->attach($event->route, 'consent');
            }
        });

        // A sign-up creates the account in `verify`: record what was sent with the code. Never fails the sign-up.
        Event::listen(UserRegistered::class, function (UserRegistered $event): void {
            if (request()->route()?->getName() !== 'client.auth.verify') {
                return;
            }

            try {
                $this->app->make(ConsentService::class)->recordSignup((int) $event->user->getKey(), (array) request()->input('consents', []));
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /** A route list built earlier in the process (permissions:sync, a seeder) caches the middleware: drop that cache. */
    private function attach(Route $route, string $middleware): void
    {
        if (! in_array($middleware, $route->middleware(), true)) {
            $route->middleware($middleware);
        }

        $route->computedMiddleware = null;
    }

    /** A signed-in route of a guarded prefix. Read middleware(), never gatherMiddleware(): that would freeze the list. */
    private function guards(Route $route): bool
    {
        $prefixes = match (config('consent.guard')) {
            'client'          => ['api/v1/client/'],
            'client-provider' => ['api/v1/client/', 'api/v1/provider/'],
            default           => [],
        };

        if ($prefixes === [] || ! Str::startsWith($route->uri(), $prefixes)) {
            return false;
        }

        foreach ($route->middleware() as $middleware) {
            if (is_string($middleware) && ($middleware === 'auth' || str_starts_with($middleware, 'auth:'))) {
                return true;
            }
        }

        return false;
    }

    private function assertOptions(): void
    {
        $rules = [
            'guard'           => ['CONSENT_GUARD', ['client', 'client-provider', 'off']],
            'signup'          => ['CONSENT_SIGNUP', ['required', 'off']],
            'on_delete'       => ['CONSENT_ON_DELETE', ['clear', 'keep']],
            'retention_years' => ['CONSENT_RETENTION_YEARS', ['1', '2', '5', '10', 'forever']],
        ];

        foreach ($rules as $key => [$env, $allowed]) {
            $value = (string) config("consent.{$key}");

            if (! in_array($value, $allowed, true)) {
                throw new ConsentMisconfigured($env.' must be one of '.implode(', ', $allowed)." (got [{$value}]).");
            }
        }
    }
}
