<?php

declare(strict_types=1);

/** Reports and blocks of the signed-in user, loaded under /api/v1/client with the client group's auth (identity). */

use Illuminate\Support\Facades\Route;
use Modules\Reports\Http\Controllers\Client\BlockController;
use Modules\Reports\Http\Controllers\Client\ReportController;

Route::controller(ReportController::class)->prefix('reports')->name('client.reports.')->group(function () {
    Route::get('reasons', 'reasons')->name('reasons');
    Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
});

Route::controller(BlockController::class)->prefix('blocks')->name('client.blocks.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::put('{user}', 'store')->whereNumber('user')->middleware('throttle:60,1')->name('store');
    Route::delete('{user}', 'destroy')->whereNumber('user')->name('destroy');
});
