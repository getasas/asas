<?php

declare(strict_types=1);

namespace Modules\Media;

use Illuminate\Support\ServiceProvider;
use Modules\Media\Commands\CleanOrphanedMedia;
use Modules\Media\Contracts\MediaStorageInterface;
use Modules\Media\Services\FileUploadService;
use Modules\Media\Services\ImageProcessor;
use Modules\Media\Services\MediaStorage;

class MediaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MediaStorageInterface::class, MediaStorage::class);
        $this->app->singleton(ImageProcessor::class);
        $this->app->singleton(FileUploadService::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->mergeConfigFrom(__DIR__.'/../config/media.php', 'media');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');

        if ($this->app->runningInConsole()) {
            $this->commands([
                CleanOrphanedMedia::class,
            ]);
        }

        $this->publishes([
            __DIR__.'/../config/media.php' => config_path('media.php'),
        ], 'media-config');
    }
}
