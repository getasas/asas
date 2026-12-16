<?php

declare(strict_types=1);

/** Chat, logged-in side: loaded under /api/v1/client with the client group's auth (identity). Who may see a thread is decided by the record's module. */

use Illuminate\Support\Facades\Route;
use Modules\Chat\Http\Controllers\Client\ChatController;

Route::controller(ChatController::class)->prefix('chat')->name('client.chat.')->group(function () {
    Route::get('threads', 'index')->name('index');
    Route::get('unread', 'unread')->name('unread');
    Route::get('{type}/{id}', 'show')->whereNumber('id')->name('show');
    Route::get('{type}/{id}/messages', 'messages')->whereNumber('id')->name('messages');
    Route::post('{type}/{id}/messages', 'send')->whereNumber('id')->name('send');
    Route::put('{type}/{id}/messages/{message}', 'update')->whereNumber(['id', 'message'])->name('update');
    Route::delete('{type}/{id}/messages/{message}', 'destroy')->whereNumber(['id', 'message'])->name('destroy');
    Route::post('{type}/{id}/read', 'read')->whereNumber('id')->name('read');
});
