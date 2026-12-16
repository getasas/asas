<?php

declare(strict_types=1);

/** Consent, admin side: loaded under /api/v1/admin with rbac.auto (the route name is the permission). */

use Illuminate\Support\Facades\Route;
use Modules\Consent\Http\Controllers\Admin\AcceptanceController;
use Modules\Consent\Http\Controllers\Admin\DocumentController;

Route::controller(DocumentController::class)->prefix('consent-documents')->name('admin.consent-documents.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('{document}', 'show')->whereNumber('document')->name('show');
    Route::put('{document}', 'update')->whereNumber('document')->name('update');
    Route::delete('{document}', 'destroy')->whereNumber('document')->name('destroy');
    Route::post('{document}/publish', 'publish')->whereNumber('document')->name('publish');
});

Route::get('consent-acceptances', [AcceptanceController::class, 'index'])->name('admin.consent-acceptances.index');
