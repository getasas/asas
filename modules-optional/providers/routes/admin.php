<?php

declare(strict_types=1);

/**
 * Providers, admin side: loaded under /api/v1/admin with rbac.auto (the route name is the permission).
 * Approving an application or a profile or bank change is done in the approvals inbox (admin.approvals.*).
 */

use Illuminate\Support\Facades\Route;
use Modules\Providers\Http\Controllers\Admin\ProviderController;

Route::controller(ProviderController::class)->prefix('providers')->name('admin.providers.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('debts', 'debts')->name('debts');
    Route::get('{provider}/debt', 'debt')->whereNumber('provider')->name('debts.show');
    Route::post('{provider}/debt/paid', 'debtPaid')->whereNumber('provider')->name('debts.paid');
    Route::post('{provider}/debt/write-off', 'debtWriteOff')->whereNumber('provider')->name('debts.write-off');
    Route::get('{provider}', 'show')->whereNumber('provider')->name('show');
    Route::post('{provider}/suspend', 'suspend')->whereNumber('provider')->name('suspend');
    Route::post('{provider}/activate', 'activate')->whereNumber('provider')->name('activate');
    Route::post('{provider}/close', 'close')->whereNumber('provider')->name('close');
    Route::put('{provider}/gateway-destination', 'gateway')->whereNumber('provider')->name('gateway');
});
