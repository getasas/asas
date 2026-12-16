<?php

declare(strict_types=1);

/**
 * Contact module, admin routes. The provider applies /api/v1/admin and auth:api, active, rbac.auto.
 */

use Illuminate\Support\Facades\Route;
use Modules\Contact\Http\Controllers\Admin\ContactMessageController;

Route::controller(ContactMessageController::class)->prefix('contact-messages')->name('admin.contact-messages.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{id}', 'show')->name('show');
    Route::post('/{id}/reply', 'reply')->name('reply');
    Route::delete('/{id}', 'destroy')->name('destroy');
});
