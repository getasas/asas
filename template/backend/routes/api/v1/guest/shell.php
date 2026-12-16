<?php

declare(strict_types=1);

/**
 * Media upload of the shell, loaded under /api/v1/client. Public content (sliders, static pages and faqs,
 * geo lookups) lives in the sliders, static-pages and geo modules.
 *
 * Logged in by default (the `client` route group; no group, no route). With config('media.public_upload')
 * on (MEDIA_PUBLIC_UPLOAD, for uploads before sign-up), guests may upload, limited per IP per hour
 * (media.guest_upload_per_hour).
 */

use App\Http\Controllers\Api\V1\Client\GeneralController;
use App\Support\Modules\RouteGroups;
use Illuminate\Support\Facades\Route;

$upload = config('media.public_upload') ? ['throttle:media-guest-upload'] : RouteGroups::middleware('client');

if ($upload !== null) {
    Route::controller(GeneralController::class)->middleware($upload)->name('client.')->group(function () {
        Route::post('upload', 'uploadMedia')->name('upload');
    });
}
