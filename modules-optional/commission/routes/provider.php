<?php

declare(strict_types=1);

/**
 * Commission, the provider's side: /api/v1/provider/{provider}/commission/... for members who hold earnings.view
 * (owner, manager). Loaded by CommissionServiceProvider with the client auth group, like the providers module's own.
 */

use Illuminate\Support\Facades\Route;
use Modules\Commission\Http\Controllers\Provider\CommissionController;

Route::controller(CommissionController::class)->prefix('commission')->middleware('provider.can:earnings.view')->name('provider.commission.')->group(function () {
    Route::get('statements', 'statements')->name('statements.index');
    Route::get('statements/{statement}', 'statement')->whereNumber('statement')->name('statements.show');
    Route::get('documents/{document}', 'document')->whereNumber('document')->name('documents.show');
    Route::get('documents/{document}/print', 'print')->whereNumber('document')->name('documents.print');
});
