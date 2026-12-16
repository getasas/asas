<?php

declare(strict_types=1);

/** A user's own favorites, loaded under /api/v1/client with the client group's auth (identity). */

use Illuminate\Support\Facades\Route;
use Modules\Favorites\Http\Controllers\Client\FavoriteController;

Route::controller(FavoriteController::class)->prefix('favorites')->name('client.favorites.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('check', 'check')->name('check');

    $item = ['type' => '[a-z0-9_]{1,40}', 'id' => '[1-9][0-9]{0,17}'];
    Route::put('{type}/{id}', 'add')->where($item)->middleware('throttle:60,1')->name('add');
    Route::delete('{type}/{id}', 'remove')->where($item)->name('remove');
});
