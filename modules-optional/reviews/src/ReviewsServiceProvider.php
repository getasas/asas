<?php

declare(strict_types=1);

namespace Modules\Reviews;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\RouteGroups;
use App\Support\Modules\UserRelations;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Modules\Providers\Models\Provider;
use Modules\Reviews\Console\RebuildAggregatesCommand;
use Modules\Reviews\Exceptions\ReviewsMisconfigured;
use Modules\Reviews\Links\BookingReviewSource;
use Modules\Reviews\Listeners\AskForReview;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Services\Aggregator;
use Modules\Reviews\Services\ReviewService;
use Modules\Reviews\Support\ReviewSources;

class ReviewsServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'reviews';
    }

    protected function moduleCommands(): array
    {
        return [RebuildAggregatesCommand::class];
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(Aggregator::class);
    }

    public function boot(): void
    {
        $this->assertOptions();

        parent::boot();

        // Each module registers its own morph aliases (docs/MODULE-CONVENTIONS.md).
        Relation::morphMap(['review' => Review::class]);

        UserRelations::add('reviews', fn (User $user) => $user->hasMany(Review::class, 'author_id'));

        // Account deletion keeps the stars (the averages stay true) and clears the comment, the personal part.
        AccountEraser::add('reviews', fn (User $user) => $this->app->make(ReviewService::class)->eraseAuthor($user));

        // The links of other modules ship their classes into this module; each is picked up when it is there.
        if (class_exists(BookingReviewSource::class)) {
            ReviewSources::register(new BookingReviewSource);
        }

        if (config('reviews.ask_after_booking') === 'on' && class_exists(AskForReview::class)) {
            Event::subscribe(AskForReview::class);
        }

        // Providers is optional: with it, the owner and managers read their reviews and answer once.
        if (class_exists(Provider::class)) {
            $manager = (array) config('providers.abilities.manager', []);

            if (! in_array('reviews.reply', $manager, true)) {
                config(['providers.abilities.manager' => [...$manager, 'reviews.reply']]);
            }

            $this->loadProviderRoutes();
        }
    }

    /** Refused at boot, with the reason, like bookings and payments do: an option value that cannot work. */
    private function assertOptions(): void
    {
        $rules = [
            'criteria'          => ['single', 'multi'],
            'moderation'        => ['publish', 'pending'],
            'window_days'       => ['7', '14', '30', '90', 'none'],
            'edit_hours'        => ['24', '48', '168', 'off'],
            'ask_after_booking' => ['on', 'off'],
        ];

        foreach ($rules as $key => $allowed) {
            $value = (string) config("reviews.{$key}");

            if (! in_array($value, $allowed, true)) {
                throw new ReviewsMisconfigured('REVIEWS_'.strtoupper($key).' must be one of '.implode(', ', $allowed)." (got [{$value}]).");
            }
        }
    }

    /** /api/v1/provider/{provider}/...: the client group's auth, the role check is provider.can on each route. */
    private function loadProviderRoutes(): void
    {
        $auth = RouteGroups::middleware('client');

        if ($auth === null || $this->app->routesAreCached()) {
            return;
        }

        Route::prefix('api/v1/provider/{provider}')
            ->middleware(array_merge(['api', 'set_locale', 'cors'], $auth))
            ->whereNumber('provider')
            ->group($this->modulePath().'/routes/provider.php');
    }
}
