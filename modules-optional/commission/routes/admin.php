<?php

declare(strict_types=1);

/**
 * Commission, admin side: loaded under /api/v1/admin with rbac.auto (the route name is the permission).
 * Run `php artisan permissions:sync` after installing.
 */

use Illuminate\Support\Facades\Route;
use Modules\Commission\Http\Controllers\Admin\CommissionController;
use Modules\Commission\Http\Controllers\Admin\ReconciliationController;

Route::controller(CommissionController::class)->prefix('commission')->name('admin.commission.')->group(function () {
    Route::get('statements', 'statements')->name('statements.index');
    Route::get('statements/{statement}', 'statement')->whereNumber('statement')->name('statements.show');
    Route::get('documents', 'documents')->name('documents.index');
    Route::get('documents/{document}', 'document')->whereNumber('document')->name('documents.show');
    Route::get('documents/{document}/print', 'print')->whereNumber('document')->name('documents.print');
    Route::get('unattributed', 'unattributed')->name('unattributed');
    Route::post('close', 'close')->name('close');
});

Route::controller(ReconciliationController::class)->prefix('commission/reconciliations')->name('admin.commission.reconciliations.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('{reconciliation}', 'show')->whereNumber('reconciliation')->name('show');
    Route::post('items/{item}/acknowledge', 'acknowledge')->whereNumber('item')->name('acknowledge');
});
