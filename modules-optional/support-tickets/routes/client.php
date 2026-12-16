<?php

declare(strict_types=1);

/** Support tickets, the user's side: under /api/v1/client with the client group's auth (identity). Own tickets only. */

use Illuminate\Support\Facades\Route;
use Modules\SupportTickets\Http\Controllers\Client\TicketController;

Route::controller(TicketController::class)->prefix('support-tickets')->name('client.support-tickets.')->group(function () {
    Route::get('form', 'form')->name('form');
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('{ticket}', 'show')->whereNumber('ticket')->name('show');
    Route::post('{ticket}/replies', 'reply')->whereNumber('ticket')->name('reply');
    Route::post('{ticket}/close', 'close')->whereNumber('ticket')->name('close');
});
