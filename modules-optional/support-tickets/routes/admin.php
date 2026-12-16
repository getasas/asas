<?php

declare(strict_types=1);

/** Support tickets, the staff side: under /api/v1/admin with rbac.auto (the route name is the permission). */

use Illuminate\Support\Facades\Route;
use Modules\SupportTickets\Http\Controllers\Admin\CategoryController;
use Modules\SupportTickets\Http\Controllers\Admin\TicketController;

Route::controller(TicketController::class)->prefix('support-tickets')->name('admin.support-tickets.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('assignees', 'assignees')->name('assignees');
    Route::get('{ticket}', 'show')->whereNumber('ticket')->name('show');
    Route::put('{ticket}', 'update')->whereNumber('ticket')->name('update');
    Route::post('{ticket}/replies', 'reply')->whereNumber('ticket')->name('reply');
    Route::post('{ticket}/notes', 'note')->whereNumber('ticket')->name('note');
    Route::post('{ticket}/assign', 'assign')->whereNumber('ticket')->name('assign');
    Route::post('{ticket}/close', 'close')->whereNumber('ticket')->name('close');
    Route::post('{ticket}/reopen', 'reopen')->whereNumber('ticket')->name('reopen');
});

Route::controller(CategoryController::class)->prefix('support-ticket-categories')->name('admin.support-ticket-categories.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::put('{category}', 'update')->whereNumber('category')->name('update');
    Route::delete('{category}', 'destroy')->whereNumber('category')->name('destroy');
});
